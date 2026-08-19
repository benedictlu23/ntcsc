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
        $entries = Entry::where('derby_id', $derby_id)->get();
        return response()->json($entries);
    }
}
