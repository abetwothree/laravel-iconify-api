<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelIconifyApi\Http\Controllers;

use AbeTwoThree\LaravelIconifyApi\IconCollections\CollectionInfo;
use AbeTwoThree\LaravelIconifyApi\IconCollections\CollectionsInfo;
use AbeTwoThree\LaravelIconifyApi\IconSets\IconSetNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class IconifyCollectionsController
{
    /**
     * Answers the info of every icon set the configured sources hold, keyed by prefix.
     */
    public function index(CollectionsInfo $collections): JsonResponse
    {
        return response()->json($collections->get());
    }

    /**
     * Answers the info of the icon set named by the `prefix` query parameter.
     */
    public function show(Request $request, CollectionInfo $collection): JsonResponse
    {
        if (! $request->has('prefix')) {
            return response()->json(['error' => 'No icon set prefix specified in query string'], 404);
        }

        $prefix = $request->input('prefix');

        // `$request->string()` would stringify an array parameter instead, which is an
        // array-to-string conversion: a warning and a 500.
        if (! is_string($prefix)) {
            return response()->json(['error' => 'The prefix parameter must be a string'], 400);
        }

        try {
            return response()->json($collection->get($prefix));
        } catch (IconSetNotFoundException $exception) {
            // Mapped here, never in a render() on the exception: see IconifyIconsController::show().
            return response()->json(['error' => $exception->getMessage()], 404, [], JSON_INVALID_UTF8_SUBSTITUTE);
        }
    }
}
