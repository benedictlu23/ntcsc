<?php

namespace App\Http\Controllers\Api;

use Illuminate\Routing\Controller;
use App\Models\Derby\Derby;



use Illuminate\Http\Request;

class DerbyApiController extends Controller
{

    public function getActiveDerby()
    {
        $employees = Derby::where('status', 'OPEN')->get();
        return response()->json($employees);
    }
}
