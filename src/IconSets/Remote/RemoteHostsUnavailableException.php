<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelIconifyApi\IconSets\Remote;

use RuntimeException;

class RemoteHostsUnavailableException extends RuntimeException
{
    /**
     * Holds the hosts that were tried.
     *
     * @param  list<string>  $hosts
     */
    final private function __construct(string $message, public readonly array $hosts)
    {
        parent::__construct($message);
    }

    /**
     * Builds the exception for a request that every host failed, naming hosts and the last error but never a body.
     *
     * @param  list<string>  $hosts
     */
    public static function forHosts(array $hosts, string $lastError): self
    {
        return new self("Every remote icon host failed. Last error: {$lastError}", $hosts);
    }
}
