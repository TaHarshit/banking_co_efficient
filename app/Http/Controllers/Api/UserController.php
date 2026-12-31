<?php

namespace App\Http\Controllers\Api;

use App\Classes\Api\UserCls;
use App\General\General;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

class UserController extends Controller
{
    protected $UserCls;

    public function __construct(UserCls $UserCls)
    {
        $this->UserCls = $UserCls;
    }

    public function SignUp(Request $request)
    {
        $postData = General::stripRequest($request->all());
        $data = $this->UserCls->SignUp($postData, $request);

        return get_response($request, $data);
    }

    public function Login(Request $request)
    {
        $postData = General::stripRequest($request->all());
        $data = $this->UserCls->Login($postData);

        return get_response($request, $data);
    }

    public function GetStatus(Request $request)
    {
        $postData = General::stripRequest($request->all());
        $data = $this->UserCls->GetStatus();

        return get_response($request, $data);
    }

    public function GetProfile(Request $request)
    {
        $postData = General::stripRequest($request->all());
        $data = $this->UserCls->GetProfile($postData);

        return get_response($request, $data);
    }

    public function ForgotPassword(Request $request)
    {
        $postData = General::stripRequest($request->all());
        $data = $this->UserCls->ForgotPassword($postData);

        return get_response($request, $data);
    }

    public function ChangePassword(Request $request)
    {
        $postData = General::stripRequest($request->all());
        $data = $this->UserCls->ChangePassword($postData);

        return get_response($request, $data);
    }

    public function GetSetting(Request $request)
    {
        $postData = General::stripRequest($request->all());
        $data = $this->UserCls->GetSetting($postData, $request);

        return get_response($request, $data);
    }

    public function DeleteAccount(Request $request)
    {
        $postData = General::stripRequest($request->all());
        $data = $this->UserCls->DeleteAccount($postData);

        return get_response($request, $data);
    }

    public function ExportData(Request $request)
    {
        $data = $this->UserCls->ExportData();

        return get_response($request, $data);
    }

    public function Logout(Request $request)
    {
        $postData = General::stripRequest($request->all());
        $data = $this->UserCls->Logout($postData);

        return get_response($request, $data);
    }

    public function CompleteProfile(Request $request)
    {
        $postData = General::stripRequest($request->all());
        $data = $this->UserCls->CompleteProfile($postData, $request);

        return get_response($request, $data);
    }

    public function JoinBusiness(Request $request)
    {
        $postData = General::stripRequest($request->all());
        $data = $this->UserCls->JoinBusiness($postData);

        return get_response($request, $data);
    }

    public function UpdateProfileImages(Request $request)
    {
        $postData = General::stripRequest($request->all());
        $data = $this->UserCls->UpdateProfileImages($postData, $request);

        return get_response($request, $data);
    }

    public function ResetPassword($token)
    {
        return view('users.resetpassword', ['token' => $token]);
    }

    public function UpdatePassword(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'token' => 'required',
            'email' => 'required|email',
            'password' => [
                'required',
                'confirmed',
                Password::min(8)
                    ->mixedCase()
                    ->letters()
                    ->numbers()
                    ->symbols(),
            ],
        ]);

        if ($validator->fails()) {
            return view('users.resetpassword', [
                'token' => $request->token,
                'message' => $validator->errors()->first(),
                'icon' => 'danger',
            ]);
        }

        $response = $this->UserCls->ResetPassword($request->all());

        if ($response['code'] == 200) {
            return view('users.resetpassword', [
                'token' => $request->token,
                'message' => 'Password reset successfully. You can now log in to the app.',
                'icon' => 'success',
            ]);
        } else {
            return view('users.resetpassword', [
                'token' => $request->token,
                'message' => $response['message'],
                'icon' => 'danger',
            ]);
        }
    }

    public function subscribe(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'email' => 'required|email|max:255',
            'name' => 'nullable|string|max:150',
        ]);

        if ($validator->fails()) {
            return get_response($request, General::setResponse('VALIDATION_ERROR', $validator->errors()->first()));
        }

        $email = strtolower(trim((string) $request->input('email')));
        $name = trim((string) $request->input('name', ''));

        \App\Models\EmailSubscribe::updateOrCreate(
            ['email' => $email],
            ['name' => $name !== '' ? $name : null, 'is_subscribed' => 1]
        );
        User::where('email', $email)->update(['subscribe_newsletter' => 1]);

        return get_response($request, General::setResponse('SUCCESS', 'Subscribed successfully.'));
    }

    public function unsubscribe(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'email' => 'required|email|max:255',
        ]);

        if ($validator->fails()) {
            return get_response($request, General::setResponse('VALIDATION_ERROR', $validator->errors()->first()));
        }

        $email = strtolower(trim((string) $request->input('email')));

        \App\Models\EmailSubscribe::where('email', $email)->update(['is_subscribed' => 0]);
        User::where('email', $email)->update(['subscribe_newsletter' => 0]);

        return get_response($request, General::setResponse('SUCCESS', 'Unsubscribed successfully.'));
    }
}
