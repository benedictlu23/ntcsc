<?php

namespace App\Http\Controllers\Api\Settings;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use App\Models\Settings\SystemParameter;
use App\Models\Derby\Derby;


class SystemParameterApiController extends Controller
{

    public function getActiveDerbyTypes()
    {
        $employees = SystemParameter::where('key', 'DERBY_TYPE')->where('status', 'ACTIVE')->where('screen_id', 1)->get();
        return response()->json($employees);
    }
}
