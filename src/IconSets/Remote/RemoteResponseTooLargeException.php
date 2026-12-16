<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelIconifyApi\IconSets\Remote;

use Illuminate\Http\Client\HttpClientException;

/**
 * Thrown from a transfer callback to stop a remote response that has passed the byte limit.
 *
 * An HttpClientException, so the client catches it even where Guzzle 7 rethrows a progress callback's error unwrapped.
 */
class RemoteResponseTooLargeException extends HttpClientException
{
    /**
     * Builds the exception for a response over the limit, naming only the limit.
     */
    public static function overLimit(int $limit): self
    {
        return new self("response body over {$limit} bytes");
    }
}
