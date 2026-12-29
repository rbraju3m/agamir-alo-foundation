<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Search;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** For the search at the top of each page. It answers with JSON, because it searches while someone types. */
class SearchController extends Controller
{
    public function __invoke(Request $request, Search $search, #[CurrentUser] User $user): JsonResponse
    {
        $input = $request->validate(['search' => ['nullable', 'string', 'max:100']]);

        return response()->json((object) $search->find($input['search'] ?? '', $user))->header('Cache-Control', 'private, no-store');
    }
}
