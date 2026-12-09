<?php

namespace App\Http\Controllers;

use App\Services\AiFlightSearch;
use Illuminate\Http\Request;

class AiSearchController extends Controller
{
    /**
     * Homepage "Search with AI": free-text request -> flight results URL.
     */
    public function flights(Request $request, AiFlightSearch $search)
    {
        if (!\App\Models\Module::isOn('ai_search')) {
            return response()->json(['success' => false, 'message' => 'Search with AI is not active at the moment.'], 403);
        }

        $data = $request->validate([
            'query' => 'required|string|min:3|max:500',
        ]);

        return response()->json($search->search($data['query']));
    }
}
