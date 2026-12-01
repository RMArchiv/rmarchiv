<?php

/*
 * rmarchiv.de
 * (c) 2016-2017 by Marcel 'ryg' Hering
 */

namespace App\Http\Controllers\Auth;

use App\Events\Obyx;
use App\Models\User;
use App\Services\RegistrationDefaults;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Validator;
use Illuminate\Foundation\Auth\RegistersUsers;

class RegisterController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | Register Controller
    |--------------------------------------------------------------------------
    |
    | This controller handles the registration of new users as well as their
    | validation and creation. By default this controller uses a trait to
    | provide this functionality without requiring any additional code.
    |
    */

    use RegistersUsers;

    /**
     * Where to redirect users after login / registration.
     *
     * @var string
     */
    protected $redirectTo = '/';

    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct()
    {
        $this->middleware('guest');
    }

    /**
     * Get a validator for an incoming registration request.
     *
     * @param array $data
     *
     * @return \Illuminate\Contracts\Validation\Validator
     */
    protected function validator(array $data)
    {
        return Validator::make($data, [
            'my_name'   => 'bail|nullable|string|honeypot',
            'my_time'   => 'bail|required|string|max:4096|honeytime:5',
            'name'      => 'bail|required|string|max:255|unique:users,name',
            'email'     => 'bail|required|string|email|max:255|unique:users,email',
            'password'  => ['bail', 'required', 'string', 'min:8', 'max:72', 'confirmed',
                function ($attribute, $value, $fail) {
                    if (strlen($value) > 72) { $fail(__('validation.max.string', ['attribute' => $attribute, 'max' => 72])); }
                }],
            'captcha'   => 'bail|required|string|max:255|captcha',
        ]);
    }

    /**
     * Create a new user instance after a valid registration.
     *
     * @param array $data
     *
     * @return User
     */
    protected function create(array $data)
    {
        $defaults = app(RegistrationDefaults::class);
        $user = DB::transaction(function () use ($data, $defaults) {
            try {
                $role = $defaults->role();
            } catch (\RuntimeException $exception) {
                abort(503);
            }
            $user = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => Hash::make($data['password']),
                'is_admin' => 0,
            ]);
            $defaults->initialize($user, $role);

            return $user;
        });

        event(new Obyx('register', $user->id));

        return $user;
    }
}
