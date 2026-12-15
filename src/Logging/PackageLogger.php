<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelIconifyApi\Logging;

use AbeTwoThree\LaravelIconifyApi\Cache\CacheRepository;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Throwable;

/**
 * The only way the package writes logs: silent until `iconify-api.log_channel` names a channel.
 */
class PackageLogger
{
    /**
     * Seconds a keyed message is held back after it logs.
     */
    public const REPEAT_WINDOW_SECONDS = 86400;

    /**
     * The channel to write to, or null while logging is off.
     */
    protected ?string $channel;

    /**
     * Keyed messages this instance already logged or skipped, mapped to when they may log again.
     *
     * @var array<string, int>
     */
    protected array $heldBack = [];

    /**
     * Takes the cache that remembers keyed messages across requests, and reads the log channel once.
     *
     * @throws InvalidArgumentException When `iconify-api.log_channel` is neither null nor a string.
     */
    public function __construct(
        protected CacheRepository $cache,
    ) {
        $this->channel = self::channelFromConfig();
    }

    /**
     * Reads `iconify-api.log_channel`, returning null when it is null, empty or missing.
     *
     * @throws InvalidArgumentException When the value is neither null nor a string.
     */
    public static function channelFromConfig(): ?string
    {
        $channel = config()->get('iconify-api.log_channel');

        if ($channel !== null && ! is_string($channel)) {
            throw new InvalidArgumentException(
                'The iconify-api.log_channel config must be a log channel name, or null to turn package logging off.'
            );
        }

        return $channel === '' ? null : $channel;
    }

    /**
     * Writes a line to the configured channel, every time it is called.
     *
     * @param  array<string, mixed>  $context
     */
    public function log(string $level, string $message, array $context = []): void
    {
        if ($this->channel === null) {
            return;
        }

        Log::channel($this->channel)->log($level, $message, $context);
    }

    /**
     * Writes a line unless the same key logged within the last `$seconds`, a day by default.
     *
     * A write that throws releases its claim before rethrowing, so the next call tries the line again.
     *
     * @param  list<string>  $key  The parts that identify the message, such as its kind and the icon set prefix.
     * @param  array<string, mixed>  $context
     */
    public function logOnce(
        array $key,
        string $level,
        string $message,
        array $context = [],
        int $seconds = self::REPEAT_WINDOW_SECONDS,
    ): void {
        if ($this->channel === null) {
            return;
        }

        // serialize() is byte-safe and length-prefixes each part, so ['a:b', 'c'] and ['a', 'b:c'] stay distinct.
        // json_encode() would throw on an icon name holding invalid UTF-8.
        $id = serialize($key);
        $now = now()->getTimestamp();

        if (($this->heldBack[$id] ?? 0) > $now) {
            return;
        }

        // Claim before memoising, so a cache that throws leaves nothing holding back the retry.
        $claimed = $this->cache->claimLogMark($id, $seconds);
        $this->heldBack[$id] = $now + $seconds;

        if (! $claimed) {
            return;
        }

        try {
            $this->log($level, $message, $context);
        } catch (Throwable $e) {
            // A line that was never written must not hold back the retry once the channel is fixed.
            unset($this->heldBack[$id]);
            $this->cache->releaseLogMark($id);

            throw $e;
        }
    }
}
