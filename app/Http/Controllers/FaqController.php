<?php

/*
 * rmarchiv.de
 * (c) 2016-2017 by Marcel 'ryg' Hering
 */

namespace App\Http\Controllers;

use App\Models\Faq;
use Illuminate\Http\Request;

class FaqController extends Controller
{
    public function index()
    {
        $faq = Faq::orderBy('cat', 'asc')
            ->orderBy('title', 'asc')
            ->get()
            ->groupBy('cat');

        return view('faq.index', [
            'faq' => $faq,
        ]);
    }

    public function create()
    {
        abort_unless(\Auth::user()?->hasPermission('create-faq') && !\Auth::user()->isBanned(), 403);
        return view('faq.create', [
            'faqEntry' => new Faq(),
            'formAction' => url('faq'),
            'submitLabel' => trans('app.add_faq'),
            'isEdit' => false,
        ]);
    }

    public function store(Request $request)
    {
        abort_unless(\Auth::user()?->hasPermission('create-faq') && !\Auth::user()->isBanned(), 403);
        $this->validate($request, [
            'cat'   => 'required|string|max:255',
            'title' => 'required|string|max:255',
            'msg'   => 'required|string|max:5000',
        ]);
        $html = (string) \Markdown::convert($request->input('msg'));
        abort_if(mb_strlen($html) > 6000, 422);

        \DB::table('faq')->insert([
            'user_id' => \Auth::id(),
            'cat'       => $request->get('cat'),
            'title'     => $request->get('title'),
            'desc_md'   => $request->get('msg'),
            'desc_html' => $html,
        ]);

        return redirect()->action('FaqController@index');
    }

    public function edit($id)
    {
        abort_unless(\Auth::user()?->hasPermission('create-faq') && !\Auth::user()->isBanned(), 403);
        $faqEntry = Faq::whereId($id)->firstOrFail();

        return view('faq.create', [
            'faqEntry' => $faqEntry,
            'formAction' => route('faq.update', $faqEntry->id),
            'submitLabel' => trans('app.save_note'),
            'isEdit' => true,
        ]);
    }

    public function update(Request $request, $id)
    {
        abort_unless(\Auth::user()?->hasPermission('create-faq') && !\Auth::user()->isBanned(), 403);
        $this->validate($request, [
            'cat'   => 'required|string|max:255',
            'title' => 'required|string|max:255',
            'msg'   => 'required|string|max:5000',
        ]);

        $faqEntry = Faq::whereId($id)->firstOrFail();
        $faqEntry->cat = $request->get('cat');
        $faqEntry->title = $request->get('title');
        $faqEntry->desc_md = $request->get('msg');
        $html = (string) \Markdown::convert($request->input('msg'));
        abort_if(mb_strlen($html) > 6000, 422);
        $faqEntry->desc_html = $html;
        $faqEntry->save();

        return redirect()->action('FaqController@index');
    }
}
