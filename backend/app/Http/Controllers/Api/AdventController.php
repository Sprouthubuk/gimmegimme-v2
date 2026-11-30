<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\RefusedException;
use App\Http\Controllers\Controller;
use App\Services\Advent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The signed-in player's Advent Calendar (docs/advent-calendar.md). */
class AdventController extends Controller
{
    public function __construct(private Advent $advent) {}

    public function show(Request $request): JsonResponse
    {
        if (! Advent::showing()) {
            throw new RefusedException('The Advent Calendar isn’t open.', 'advent_off', 404);
        }

        return response()->json($this->advent->calendar($request->user()));
    }

    public function open(Request $request, int $day): JsonResponse
    {
        return response()->json($this->advent->open($request->user(), $day));
    }
}
