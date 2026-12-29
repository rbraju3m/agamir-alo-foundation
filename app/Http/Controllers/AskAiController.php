<?php

namespace App\Http\Controllers;

use App\Services\AskAi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Answers the "Ask AI" window with JSON, because the window stays open over the page. */
class AskAiController extends Controller
{
    public function __invoke(Request $request, AskAi $ai): JsonResponse
    {
        abort_unless(AskAi::isOn(), 404);

        /** @var array{question: string, history?: list<array{role: string, content: string}>} $input */
        $input = $request->validate([
            'question' => ['required', 'string', 'max:500'],
            'history' => ['array', 'list', 'max:4'],
            'history.*.role' => ['required', 'in:user,assistant'],
            'history.*.content' => ['required', 'string', 'max:6000'],
        ]);

        return response()->json($ai->ask($input['question'], $input['history'] ?? []))->header('Cache-Control', 'private, no-store');
    }
}
