<?php

namespace App\Http\Controllers\Api;

use Illuminate\Routing\Controller;
use App\Models\Derby\Derby;
use App\Models\DerbyEntry\Entry;
use Illuminate\Http\Request;



class DerbyApiController extends Controller
{

    public function getActiveDerby()
    {
        $employees = Derby::where('status', 'OPEN')->get();
        return response()->json($employees);
    }

    public function getDerbyEntries(Request $request)
    {
        $derby_id = $request->query('derby_id');
        $search = $request->query('search');

        if (! $derby_id) {
            return response()->json([]);
        }

        $entries = Entry::where('derby_id', $derby_id)
            ->when($search, function ($query, $search) {
                $query->where(function ($q) use ($search) {
                    $q->where('entry_name', 'like', "%{$search}%")
                      ->orWhere('owner', 'like', "%{$search}%");
                });
            })
            ->get();

        return response()->json($entries);
    }
}
