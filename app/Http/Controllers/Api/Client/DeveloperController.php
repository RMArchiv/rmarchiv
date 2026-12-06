<?php

namespace App\Http\Controllers\Api\Client;

use App\Http\Controllers\Controller;
use App\Models\Developer;
use Illuminate\Http\Request;

class DeveloperController extends Controller
{
    public function index(){
        $developers = Developer::visibleTo(null)->get();
        $date = Developer::visibleTo(null)->latest()->first()?->created_at;

        $ret = [
            'date' => $date,
            'developers' => $developers
        ];

        return $ret;
    }
}
