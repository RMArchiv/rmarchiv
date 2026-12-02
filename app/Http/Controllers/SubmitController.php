<?php

/*
 * rmarchiv.de
 * (c) 2016-2017 by Marcel 'ryg' Hering
 */

namespace App\Http\Controllers;

use App\Events\Obyx;
use App\Models\Logo;
use Illuminate\Http\Request;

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
        abort_unless(\App\Services\UploadContent::image($file->getRealPath(), strtolower($file->getClientOriginalExtension())), 422);
        $imageName = \Storage::putFile('logos', $file);
        abort_unless(is_string($imageName), 503);

        $l = new Logo();
        $l->extension = \Storage::mimeType($imageName);
        $l->filename = $imageName;
        $l->title = $request->get('logoname');
        $l->user_id = \Auth::id();
        try {
            \DB::transaction(function () use ($l) {
                if (!$l->save()) {
                    throw new \RuntimeException('Logo could not be persisted.');
                }
            });
        } catch (\Throwable $e) {
            try {
                if (!\DB::table('logos')->where('filename', $imageName)->exists()) {
                    \Storage::delete($imageName);
                }
            } catch (\Throwable) {
                report(new \RuntimeException('Logo upload outcome requires review.'));
            }
            throw $e;
        }

        event(new Obyx('logo-add', \Auth::id()));

        return redirect()->route('submit.logo.success');
    }

    public function content_attachment_submit(Request $request, string $context)
    {
        abort_unless($request->user() && !$request->user()->isBanned(), 403);
        \Debugbar::disable();
        $request->validate(['upload' => 'required|image|mimes:jpeg,png,gif,webp|max:2048']);
        $url = app(\App\Services\ContentAttachments::class)->upload($request->user(), $request->file('upload'), $context);
        return response()->json(['url' => $url, 'filename' => $url, 'success' => 1])
            ->header('Cache-Control', 'private, no-store');
    }

    public function message_attachment_submit(Request $request)
    {
        abort_unless($request->user() && !$request->user()->isBanned(), 403);
        \Debugbar::disable();
        $request->validate(['upload' => 'required|image|mimes:jpeg,png,gif,webp|max:2048']);
        $url = app(\App\Services\MessageAttachments::class)->upload($request->user(), $request->file('upload'));
        return response()->json(['url' => $url, 'filename' => $url, 'success' => 1])
            ->header('Cache-Control', 'private, no-store');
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

        abort_unless(\App\Services\UploadContent::image($file->getRealPath(), strtolower($file->getClientOriginalExtension())), 422);
        $imageName = \Storage::putFile('attachments', $file);
        abort_unless(is_string($imageName), 503);

        $response['url'] = url('/').'/storage/'.$imageName;
        $response['success'] = 1;
        $response['message'] = 'Bild wurde erfolgreich hochgeladen.';
        $response['filename'] = url('/').'/storage/'.$imageName;

        return json_encode($response);
    }
}
