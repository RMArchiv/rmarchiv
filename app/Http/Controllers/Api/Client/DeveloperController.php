<?php

namespace App\Http\Controllers\Api\Client;

use App\Http\Controllers\Controller;
use App\Models\Developer;
use Illuminate\Http\Request;

class DeveloperController extends Controller
{
    public function index(){
        $developers = Developer::visibleTo(request()->user())->get();
        $date = Developer::visibleTo(request()->user())->latest()->first()?->created_at;

        $ret = [
            'date' => $date,
            'developers' => $developers
        ];

        return $ret;
    }
}
