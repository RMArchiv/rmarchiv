<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\PrivacyDeliveryStore;
use App\Services\RestrictedPrivacyExport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class PrivacyDeliveryController extends Controller
{
    private function guard(Request $request,array $fields,bool $owner=false): void
    {
        abort_unless(PrivacyDeliveryStore::enabled(),404);
        abort_unless(app()->environment('testing') || ($request->isSecure()
            && $request->getSchemeAndHttpHost()===config('app.url')),403);
        abort_if($request->query()!==[] || array_diff(array_keys($request->all()),$fields),422);
        if ($owner) {
            abort_unless(Auth::guard('web')->check(),403);
            app(PrivacyDeliveryStore::class)->operator($request->user());
        } else {
            abort_unless(Auth::guard('web')->guest(),403);
        }
    }

    private function id(mixed $value): int
    {
        abort_unless(is_string($value)||is_int($value),422);
        abort_unless(preg_match('/\A[1-9][0-9]{0,18}\z/',(string)$value)
            && (string)(int)$value===(string)$value,422);
        return (int)$value;
    }

    private function view(string $stage,array $data=[],int $status=200): Response
    {
        return response()->view('privacy.delivery',['stage'=>$stage]+$data,$status);
    }

    private function fail(\Throwable $error,string $stage): Response
    {
        // Never render or log the submitted code, password, grant, or payload.
        $status=$error instanceof HttpExceptionInterface?$error->getStatusCode():503;
        if (!in_array($status,[403,404,409,413,422,503],true)) $status=503;
        return $this->view($stage,['failed'=>true],$status);
    }

    public function show(Request $request): Response
    {
        $this->guard($request,[]);
        return $this->view('login');
    }

    public function login(Request $request,PrivacyDeliveryStore $store): Response
    {
        $this->guard($request,['_token','subject','password']);
        $request->session()->forget(PrivacyDeliveryStore::SESSION_SUBJECT);
        try {
            $id=$this->id($request->input('subject'));
            $code=$request->input('password');
            abort_unless(is_string($code),403);
            $request->session()->regenerate(true);
            $store->login($id,$code,$request->session()->getId());
            $request->session()->put(PrivacyDeliveryStore::SESSION_SUBJECT,$id);
            return redirect()->route('privacy-delivery.ready');
        } catch (\Throwable $error) {
            return $this->fail($error,'login');
        }
    }

    public function ready(Request $request,PrivacyDeliveryStore $store): Response
    {
        $this->guard($request,[]);
        try {
            $id=$this->id($request->session()->get(PrivacyDeliveryStore::SESSION_SUBJECT));
            $store->ready($id,$request->session()->getId());
            return $this->view('download');
        } catch (\Throwable $error) {
            $request->session()->forget(PrivacyDeliveryStore::SESSION_SUBJECT);
            return $this->fail($error,'login');
        }
    }

    public function download(Request $request): Response
    {
        $this->guard($request,['_token']);
        try {
            $id=$this->id($request->session()->get(PrivacyDeliveryStore::SESSION_SUBJECT));
            return RestrictedPrivacyExport::download($id,$request->session()->getId());
        } catch (\Throwable $error) {
            return $this->fail($error,'login');
        } finally {
            $request->session()->forget(PrivacyDeliveryStore::SESSION_SUBJECT);
            $request->session()->regenerate(true);
        }
    }

    public function operator(Request $request): Response
    {
        $this->guard($request,[],true);
        return $this->view('operator');
    }

    private function reauthenticate(Request $request): void
    {
        $password=$request->input('password');
        abort_unless(is_string($password) && strlen($password)<=1024
            && Hash::check($password,$request->user()->getAuthPassword()),403);
    }

    public function issue(Request $request,PrivacyDeliveryStore $store): Response
    {
        $this->guard($request,['_token','subject','subject_name','case','method','verified','password'],true);
        try {
            $this->reauthenticate($request);
            $case=$request->input('case');$method=$request->input('method');$name=$request->input('subject_name');
            abort_unless(is_string($case)&&is_string($method)&&is_string($name)&&strlen($name)<=255
                && $request->input('verified')==='1',422);
            $grant=$store->issue($request->user(),$this->id($request->input('subject')),$case,$method,true,$name);
            $request->session()->regenerateToken();
            return $this->view('issued',['grant'=>$grant]);
        } catch (\Throwable $error) {
            return $this->fail($error,'operator');
        }
    }

    public function revoke(Request $request,PrivacyDeliveryStore $store): Response
    {
        $this->guard($request,['_token','subject','password'],true);
        try {
            $this->reauthenticate($request);
            $store->revoke($request->user(),$this->id($request->input('subject')));
            $request->session()->regenerateToken();
            return $this->view('operator',['revoked'=>true]);
        } catch (\Throwable $error) {
            return $this->fail($error,'operator');
        }
    }
}
