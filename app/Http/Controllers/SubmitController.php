<?php

/*
 * rmarchiv.de
 * (c) 2016-2017 by Marcel 'ryg' Hering
 */

namespace App\Http\Controllers;

use App\Events\Obyx;
use App\Models\Logo;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

class SubmitController extends Controller
{
    public function index()
    {
        //Zeige Submit View
        return view('submit.index');
    }

    public function logo_index()
    {
        //Zeige View zum Einsenden eines Logos
        return view('submit.logo.index');
    }

    public function logo_add(Request $request)
    {
        $this->validate($request, [
            'file'     => 'required|image|mimes:jpeg,png,jpg,gif,webp|max:2048',
            'logoname' => 'required|string|max:255',
        ]);

        $file = $request->file('file');
        $extorig = $file->getExtension();

        $imageName = \Storage::putFile('logos', new UploadedFile($file->path(), $file->getClientOriginalName()));
        //dd($file);



        $l = new Logo();
        $l->extension = \Storage::mimeType($imageName);
        $l->filename = str_replace($extorig, '', $imageName);
        $l->title = $request->get('logoname');
        $l->user_id = \Auth::id();
        $l->save();

        event(new Obyx('logo-add', \Auth::id()));

        return redirect()->route('submit.logo.success');
    }

    public function attachment_submit(Request $request)
    {
        abort_unless(\Auth::check() && !\Auth::user()->isBanned(), 403);
        \Debugbar::disable();
        $request->validate(['upload' => 'required|image|mimes:jpeg,png,gif,webp|max:2048']);
        $file = $request->file('upload');
        if($file == null) {
            return response('Error during upload', 403);
        }

        $imageName = \Storage::putFile('attachments', new UploadedFile($file->path(), $file->getClientOriginalName()));

        $response['url'] = url('/').'/storage/'.$imageName;
        $response['success'] = 1;
        $response['message'] = 'Bild wurde erfolgreich hochgeladen.';
        $response['filename'] = url('/').'/storage/'.$imageName;

        return json_encode($response);
    }
}
