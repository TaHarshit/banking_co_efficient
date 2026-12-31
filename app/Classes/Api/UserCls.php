<?php

namespace App\Classes\Api;

use App\General\General;
use App\General\Validate;
use App\Models\Business;
use App\Repositories\Api\SettingsRepository;
use App\Repositories\Api\UserRepository;
use Exception;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;

class UserCls
{
    protected $UserRep;

    protected $ProfileImgRep;

    protected $SettingRep;

    public function __construct(UserRepository $UserRep, SettingsRepository $SettingRep)
    {
        $this->UserRep = $UserRep;
        $this->SettingRep = $SettingRep;
    }

    public function SignUp($postData, $request)
    {

        try {
            // Simplified signup - require only essential fields including unique username
            $requiredValidate = Validate::required($postData, ['name', 'username', 'email', 'password', 'device_token', 'platform']);
            if ($requiredValidate->fails()) {
                return General::setResponse('VALIDATION_ERROR', $requiredValidate->errors()->first());
            }

            $emailValidate = Validate::email($postData, ['email']);
            if ($emailValidate->fails()) {
                return General::setResponse('VALIDATION_ERROR', $emailValidate->errors()->first());
            }

            // Validate unique email
            $uniqueEmailValidate = Validate::unique($postData, ['email']);
            if ($uniqueEmailValidate->fails()) {
                return General::setResponse('VALIDATION_ERROR', $uniqueEmailValidate->errors()->first());
            }

            // Validate unique username
            $uniqueUsernameValidate = Validate::uniqueUsername($postData, ['username']);
            if ($uniqueUsernameValidate->fails()) {
                return General::setResponse('VALIDATION_ERROR', $uniqueUsernameValidate->errors()->first());
            }

            $passwordValidator = \Illuminate\Support\Facades\Validator::make($postData, [
                'password' => [
                    'required',
                    'string',
                    \Illuminate\Validation\Rules\Password::min(8)->mixedCase()->letters()->numbers()->symbols(),
                ],
            ]);
            if ($passwordValidator->fails()) {
                return General::setResponse('VALIDATION_ERROR', $passwordValidator->errors()->first());
            }

            // Business association logic
            $businessId = null;
            $userStatus = 'active'; // Default status: 'active'=active, 'pending'=pending
            $isEmployee = false;

            if (! empty($postData['business_code'])) {
                // Validate business code
                $business = \App\Models\Business::where('business_code', $postData['business_code'])
                    ->where('status', 1)
                    ->first();

                if (! $business) {
                    return General::setResponse('VALIDATION_ERROR', 'Invalid business code. Please check and try again.');
                }

                $businessId = $business->id;

                // Check if email is in employees list
                $isEmployee = \App\Models\Employee::where('business_id', $business->id)
                    ->where('email', strtolower($postData['email']))
                    ->exists();

                // Restrict signup if not an employee and quota is full
                if (! $isEmployee && $business->getRemainingQuota() <= 0) {
                    return General::setResponse('VALIDATION_ERROR', 'Business quota is full. Please contact the business owner.');
                }

                // Set status based on employee check: 'active'=active, 'pending'=pending
                $userStatus = $isEmployee ? 'active' : 'pending';
            }

            if (array_key_exists('privacy_policy_accepted', $postData)
                && ! filter_var($postData['privacy_policy_accepted'], FILTER_VALIDATE_BOOLEAN)) {
                return General::setResponse('VALIDATION_ERROR', 'Please accept the privacy policy to register.');
            }

            if (filter_var($postData['privacy_policy_accepted'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                $postData['privacy_policy_accepted_at'] = now();
                $postData['privacy_policy_version'] = (string) ($postData['privacy_policy_version'] ?? config('consent.version', 'v1'));
            }

            DB::beginTransaction();

            // Add business_id and status to postData
            $postData['business_id'] = $businessId;
            $postData['status'] = $userStatus;

            $response = $this->UserRep->SignUp($postData);

            if ($response) {
                DB::commit();

                // Send welcome email to user
                try {
                    Mail::to($response->email)->send(new \App\Mail\SignupWelcomeMail($response));
                } catch (\Exception $mailEx) {
                    \Illuminate\Support\Facades\Log::error('Failed to send signup welcome email: '.$mailEx->getMessage());
                }

                // If user is pending approval, return success without logging in or issuing API token
                if ($userStatus === 'pending') {
                    $data = General::setResponse('SUCCESS', 'Registration submitted! Please wait for approval from the business.');
                    $data['data'] = [
                        'status' => 'pending',
                        'message' => 'Your account is pending approval from the business administrator.',
                    ];

                    return $data;
                }

                if (Auth::attempt(['email' => $postData['email'], 'password' => $postData['password']], false)) {
                    if (Auth::user()->status !== 'active') {
                        Auth::logout();

                        return General::setResponse('VALIDATION_ERROR', 'Your account is inactive please contact to admin.');
                    }

                    if (array_key_exists('privacy_policy_accepted', $postData)
                && ! filter_var($postData['privacy_policy_accepted'], FILTER_VALIDATE_BOOLEAN)) {
                        return General::setResponse('VALIDATION_ERROR', 'Please accept the privacy policy to register.');
                    }

                    if (filter_var($postData['privacy_policy_accepted'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                        $postData['privacy_policy_accepted_at'] = now();
                        $postData['privacy_policy_version'] = (string) ($postData['privacy_policy_version'] ?? config('consent.version', 'v1'));
                    }

                    DB::beginTransaction();
                    $user = $this->UserRep->GetUser(Auth::user()->id);
                    if ($postData['device_token'] != '') {
                        $this->UserRep->UpdateDeviceToken($postData['device_token'], $postData['platform'], $user->id);
                    }

                    $token = $user->createToken(config('enum.general.Apikey', ''))->accessToken;
                    $user['api_token'] = $token->token;
                    $user['device_token'] = $postData['device_token'];
                    $user['platform'] = $postData['platform'];

                    $this->UserRep->UpdateApiToken($token->token, $user->id);

                    DB::commit();

                    $data = General::setResponse('SUCCESS', 'You have successfully signed up!');
                    $data['data'] = $this->formatUserData($user, true);

                    return $data;
                } else {
                    return General::setResponse('VALIDATION_ERROR', 'Email or password is incorrect.');
                }
            } else {
                return General::setResponse('VALIDATION_ERROR', 'Something went wrong!');
            }
        } catch (Exception $e) {
            DB::rollback();

            return General::setResponse('OTHER_ERROR', $e->getMessage());
        }
    }

    public function Login($postData)
    {
        try {
            $requiredValidate = Validate::required($postData, ['email', 'password']);
            if ($requiredValidate->fails()) {
                return General::setResponse('VALIDATION_ERROR', $requiredValidate->errors()->first());
            }

            if (Auth::attempt(['email' => $postData['email'], 'password' => $postData['password']], false)) {
                $userStatus = Auth::user()->status;

                // Validate user account status
                if ($userStatus === 'deleted') {
                    Auth::logout();

                    return General::setResponse('VALIDATION_ERROR', 'This account has been deleted.');
                }

                if ($userStatus === 'pending' || $userStatus === 2 || $userStatus === '2') {
                    Auth::logout();

                    return General::setResponse('VALIDATION_ERROR', 'Your account is pending approval from the business administrator.');
                }

                if ($userStatus === 'rejected') {
                    Auth::logout();

                    return General::setResponse('VALIDATION_ERROR', 'Your account has been rejected. Please contact the business administrator.');
                }

                if (! in_array($userStatus, ['active', 1, '1'], false)) {
                    Auth::logout();

                    return General::setResponse('VALIDATION_ERROR', 'Your account is inactive please contact to admin.');
                }

                if (array_key_exists('privacy_policy_accepted', $postData)
                && ! filter_var($postData['privacy_policy_accepted'], FILTER_VALIDATE_BOOLEAN)) {
                    return General::setResponse('VALIDATION_ERROR', 'Please accept the privacy policy to register.');
                }

                if (filter_var($postData['privacy_policy_accepted'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                    $postData['privacy_policy_accepted_at'] = now();
                    $postData['privacy_policy_version'] = (string) ($postData['privacy_policy_version'] ?? config('consent.version', 'v1'));
                }

                DB::beginTransaction();
                $user = $this->UserRep->GetUser(Auth::user()->id);

                $deviceToken = $postData['device_token'] ?? '';
                $platform = $postData['platform'] ?? '';

                if ($deviceToken !== '') {
                    $this->UserRep->UpdateDeviceToken($deviceToken, $platform, $user->id);
                }
                // $user->tokens()->delete();

                $token = $user->createToken(config('enum.general.Apikey', ''))->accessToken;

                $user['api_token'] = $token->token;
                $user['device_token'] = $deviceToken;
                $user['platform'] = $platform;

                unset($user['profile_images']);

                $this->UserRep->UpdateApiToken($token->token, $user->id);

                DB::commit();

                $data = General::setResponse('SUCCESS', 'You have successfully login!');
                $data['data'] = $this->formatUserData($user, true);

                return $data;
            } else {
                return General::setResponse('VALIDATION_ERROR', 'Email or password is incorrect.');
            }
        } catch (Exception $e) {
            DB::rollback();

            return General::setResponse('OTHER_ERROR', $e->getMessage());
        }
    }

    public function SocialLogin($postData)
    {
        try {
            $requiredValidate = Validate::required($postData, ['email']);
            if ($requiredValidate->fails()) {
                return General::setResponse('VALIDATION_ERROR', $requiredValidate->errors()->first());
            }

            if (array_key_exists('privacy_policy_accepted', $postData)
                && ! filter_var($postData['privacy_policy_accepted'], FILTER_VALIDATE_BOOLEAN)) {
                return General::setResponse('VALIDATION_ERROR', 'Please accept the privacy policy to register.');
            }

            if (filter_var($postData['privacy_policy_accepted'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                $postData['privacy_policy_accepted_at'] = now();
                $postData['privacy_policy_version'] = (string) ($postData['privacy_policy_version'] ?? config('consent.version', 'v1'));
            }

            DB::beginTransaction();
            $user = $this->UserRep->GetUserBySocialId($postData['apple_id'], $postData['google_id'], $postData['email']);

            if (! empty($user)) {
                if ($user->status == 'active') {

                    // if($postData['user_type']!=$user->user_type){

                    //     return General::setResponse('VALIDATION_ERROR', 'Email is registered for the role other than your selected role.');
                    // }

                    $token = $user->createToken(config('enum.general.Apikey', ''))->accessToken;
                    //  $profile_image          = General::checkImage($user->profile_image, 'user');
                    $user['api_token'] = $token->token;
                    //   $user['profile_image']  = $profile_image;

                    $this->UserRep->UpdateApiToken($token->token, $user->id);
                    if ($postData['apple_id'] != '') {
                        $this->UserRep->UpdateSocialId('apple_id', $postData['apple_id'], $user->id);
                        $user['apple_id'] = $postData['apple_id'];
                    }
                    if ($postData['google_id'] != '') {
                        $this->UserRep->UpdateSocialId('google_id', $postData['google_id'], $user->id);
                        $user['google_id'] = $postData['google_id'];
                    }

                    // if($postData['device_token']!=""){
                    //     $this->UserRep->UpdateDeviceToken($postData['device_token'], $postData['platform'], $user->id);
                    // }

                    $result = $user;
                } else {
                    return General::setResponse('VALIDATION_ERROR', 'Your account is inactive please contact to admin.');
                }
            } else {
                $result = ['id' => '', 'user_type' => '', 'name' => '', 'surname' => '', 'email' => '', 'phone_no' => '', 'address' => '', 'description' => '', 'qualifications' => '', 'profile_image' => '', 'category_id' => '', 'sub_category_id' => '', 'apple_id' => '', 'device_token' => '', 'email_verified_at' => '', 'status' => '', 'created_at' => '', 'updated_at' => '', 'deleted_at' => '', 'token' => ''];
            }
            DB::commit();

            $data = General::setResponse('SUCCESS', 'You have successfully login!');
            $data['data'] = $this->formatUserData($result, true);

            return $data;
        } catch (Exception $e) {
            DB::rollback();

            return General::setResponse('OTHER_ERROR', $e->getMessage());
        }
    }

    public function GetStatus()
    {
        try {

            $statuses['user_status'] = Auth::user()->status;

            $data = General::setResponse('SUCCESS', 'Status get successfully.');
            $data['data'] = $statuses;

            return $data;
        } catch (Exception $e) {
            DB::rollback();

            return General::setResponse('OTHER_ERROR', $e->getMessage());
        }
    }

    public function GetProfile($postData)
    {
        try {
            $userId = Auth::id();
            if (! $userId) {
                return General::setResponse('UNAUTHORIZED', 'User not authenticated.');
            }

            $user = $this->UserRep->GetUser($userId);

            if (! empty($user)) {
                $data = General::setResponse('SUCCESS', 'Profile get successfully.');
                $data['data'] = $this->formatUserData($user, false);

                return $data;
            } else {
                return General::setResponse('VALIDATION_ERROR', 'User not found!');
            }
        } catch (Exception $e) {
            return General::setResponse('OTHER_ERROR', $e->getMessage());
        }
    }

    public function ForgotPassword($postData)
    {
        try {
            $requiredValidate = Validate::required($postData, ['email']);
            if ($requiredValidate->fails()) {
                return General::setResponse('VALIDATION_ERROR', $requiredValidate->errors()->first());
            }

            $emailValidate = Validate::email($postData, ['email']);
            if ($emailValidate->fails()) {
                return General::setResponse('VALIDATION_ERROR', $emailValidate->errors()->first());
            }

            $user = $this->UserRep->GetUserByEmail($postData['email']);
            if (! empty($user)) {
                Password::sendResetLink(['email' => $postData['email']]);
            }

            $data = General::setResponse('SUCCESS', 'If an account matches that email, we have sent a password reset link!');
            $data['data'] = [];

            return $data;
        } catch (Exception $e) {
            return General::setResponse('OTHER_ERROR', $e->getMessage());
        }
    }

    public function ChangePassword($postData)
    {
        try {
            $requiredValidate = Validate::required($postData, ['old_password', 'new_password']);
            if ($requiredValidate->fails()) {
                return General::setResponse('VALIDATION_ERROR', $requiredValidate->errors()->first());
            }

            $authUser = Auth::user();
            if (! $authUser || empty($authUser->password) || ! Hash::check($postData['old_password'], $authUser->password)) {
                return General::setResponse('VALIDATION_ERROR', "Old password doesn't match!");
            }

            $passwordValidator = \Illuminate\Support\Facades\Validator::make($postData, [
                'new_password' => [
                    'required',
                    'string',
                    \Illuminate\Validation\Rules\Password::min(8)->mixedCase()->letters()->numbers()->symbols(),
                ],
            ]);
            if ($passwordValidator->fails()) {
                return General::setResponse('VALIDATION_ERROR', $passwordValidator->errors()->first());
            }

            $this->UserRep->ChangePassword($postData['new_password']);
            $data = General::setResponse('SUCCESS', 'Password changed successfully.');
            $data['data'] = [];

            return $data;
        } catch (Exception $e) {
            return General::setResponse('OTHER_ERROR', $e->getMessage());
        }
    }

    public function GetSetting($postData = [], $request = null)
    {
        try {
            $response = $this->SettingRep->GetSettings(1);

            // Determine business scope: authenticated user's bank first, else active business_code only (never numeric business_id enumeration)
            $business = null;
            $authUser = Auth::guard('api')->user() ?? Auth::user();
            if ($authUser && ! empty($authUser->business_id)) {
                $business = Business::where('id', $authUser->business_id)->where('status', 1)->first();
            }

            if (! $business) {
                $businessCode = $request ? ($request->header('business_code') ?? $request->header('business-code') ?? $request->input('business_code')) : ($postData['business_code'] ?? null);
                if (! empty($businessCode)) {
                    $business = Business::where('business_code', $businessCode)->where('status', 1)->first();
                }
            }

            // If a business is found and has custom privacy policy, override the global privacy policy
            if ($business && $response) {
                $enText = preg_replace('/[\s\x{00a0}]+/u', '', html_entity_decode(strip_tags($business->privacy_policy ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                if ($enText !== '') {
                    $response->privacy_policy = $business->privacy_policy;
                }

                $frText = preg_replace('/[\s\x{00a0}]+/u', '', html_entity_decode(strip_tags($business->privacy_policy_fr ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                if ($frText !== '') {
                    $response->privacy_policy_fr = $business->privacy_policy_fr;
                }
            }

            $data = General::setResponse('SUCCESS', 'Setting Get successfully.');
            $data['data'] = $response;

            return $data;
        } catch (Exception $e) {
            return General::setResponse('OTHER_ERROR', $e->getMessage());
        }
    }

    public function CompleteProfile($postData, $request)
    {
        try {

            if (! empty($postData['dob'])) {
                $datedValidate = Validate::dateformat($postData, ['dob'], 'Y-m-d');
                if ($datedValidate->fails()) {
                    return General::setResponse('VALIDATION_ERROR', $datedValidate->errors()->first());
                }
            }

            $UserObj = $this->UserRep->GetUser(Auth::user()->id);

            $update_profile = [
                'name' => isset($postData['name']) ? $postData['name'] : $UserObj->name,
                'surname' => isset($postData['surname']) ? $postData['surname'] : $UserObj->surname,
                'country_code' => isset($postData['country_code']) ? $postData['country_code'] : $UserObj->country_code,
                'phone_no' => isset($postData['phone_no']) ? $postData['phone_no'] : $UserObj->phone_no,
                'job_title' => isset($postData['job_title']) ? $postData['job_title'] : $UserObj->job_title,
                'institution' => isset($postData['institution']) ? $postData['institution'] : $UserObj->institution,
                'department' => isset($postData['department']) ? $postData['department'] : $UserObj->department,
                'year_of_experience' => isset($postData['year_of_experience']) ? $postData['year_of_experience'] : $UserObj->year_of_experience,
            ];

            if (array_key_exists('privacy_policy_accepted', $postData)
                && ! filter_var($postData['privacy_policy_accepted'], FILTER_VALIDATE_BOOLEAN)) {
                return General::setResponse('VALIDATION_ERROR', 'Please accept the privacy policy to register.');
            }

            if (filter_var($postData['privacy_policy_accepted'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                $postData['privacy_policy_accepted_at'] = now();
                $postData['privacy_policy_version'] = (string) ($postData['privacy_policy_version'] ?? config('consent.version', 'v1'));
            }

            DB::beginTransaction();
            $response = $this->UserRep->CompleteProfile($update_profile, Auth::user()->id);
            DB::commit();

            $userObj = $this->UserRep->GetUser(Auth::user()->id);

            $data = General::setResponse('SUCCESS', 'Data updated successfully.');
            $data['data'] = $this->formatUserData($userObj);

            return $data;
        } catch (Exception $e) {
            return General::setResponse('OTHER_ERROR', $e->getMessage());
        }
    }

    public function UpdateProfileImages($postData, $request)
    {
        try {
            $rawFiles = $request->file('profile_image');
            $files = is_array($rawFiles) ? $rawFiles : ($rawFiles ? [$rawFiles] : []);

            if (empty($files)) {
                return General::setResponse('VALIDATION_ERROR', 'Please upload at least one valid image.');
            }

            foreach ($files as $file) {
                $fileValidator = \Illuminate\Support\Facades\Validator::make(
                    ['image' => $file],
                    ['image' => 'required|image|mimes:jpg,jpeg,png|max:2048']
                );
                if ($fileValidator->fails()) {
                    return General::setResponse('VALIDATION_ERROR', $fileValidator->errors()->first());
                }
            }

            $Image_ids = auth()->user()->profile_images->pluck('id');
            $this->ProfileImgRep->DeleteOldImages($Image_ids);

            foreach (auth()->user()->profile_images as $profile) {
                if (Storage::exists('public/profile_image/'.$profile->profile_image)) {
                    Storage::delete('public/profile_image/'.$profile->profile_image);
                }
            }

            foreach ($files as $file) {
                $extension = $file->extension() ?: 'jpg';
                $ProfileImage = \Illuminate\Support\Str::random(24).'_'.time().'.'.$extension;
                $ProfileStore = $this->ProfileImgRep->StoreProfileImage(auth()->user()->id, $ProfileImage);
                if ($ProfileStore) {
                    $file->storeAs('public/profile_image', $ProfileImage);
                }
            }

            $profile_image = [];

            $user = $this->UserRep->GetUser(Auth::user()->id);

            foreach ($user->profile_images as $key => $profile) {
                $pro = General::checkImage($profile->profile_image, 'user');
                $profile_image[] = $pro;
            }

            $data = General::setResponse('SUCCESS', 'Images Updated successfully.');
            $data['data'] = $profile_image;

            return $data;
        } catch (Exception $e) {
            return General::setResponse('OTHER_ERROR', $e->getMessage());
        }
    }

    public function Logout()
    {
        try {
            $user = Auth::user();
            if ($user) {
                $user->api_token = null;
                $user->device_token = null;
                $user->platform = null;
                $user->save();
                $user->tokens()->delete();
            }
            $data = General::setResponse('SUCCESS', 'User logged out successfully.');

            return $data;
        } catch (Exception $e) {
            return General::setResponse('OTHER_ERROR', $e->getMessage());
        }
    }

    public function DeleteAccount()
    {
        try {
            $user = auth()->user();

            if (! $user) {
                return General::setResponse('UNAUTHORIZED', 'User not authenticated.');
            }

            app(\App\Services\GdprErasureService::class)->eraseUserData($user, null, false);

            $data = General::setResponse('SUCCESS', 'User deleted successfully.');
            $data['data'] = (object) [];

            return $data;
        } catch (Exception $e) {
            return General::setResponse('OTHER_ERROR', $e->getMessage());
        }
    }

    /**
     * Export all personal and activity data for the authenticated user (GDPR Art. 15/20).
     */
    public function ExportData(): array
    {
        try {
            $user = auth()->user();

            if (! $user) {
                return General::setResponse('UNAUTHORIZED', 'User not authenticated.');
            }

            $payload = app(\App\Services\GdprErasureService::class)->exportUserData($user);

            $data = General::setResponse('SUCCESS', 'User data exported successfully.');
            $data['data'] = $payload;

            return $data;
        } catch (Exception $e) {
            return General::setResponse('OTHER_ERROR', $e->getMessage());
        }
    }

    public function ResetPassword($postData)
    {
        try {
            $credentials = [
                'email' => $postData['email'] ?? null,
                'password' => $postData['password'] ?? null,
                'password_confirmation' => $postData['password_confirmation'] ?? null,
                'token' => $postData['token'] ?? null,
            ];

            $status = Password::reset($credentials, function ($user, $password) {
                $user->password = Hash::make($password);
                $user->api_token = null;
                $user->remember_token = null;
                $user->save();
                $user->tokens()->delete();
                DB::table('sessions')->where('user_id', $user->id)->delete();
            });

            if ($status == Password::PASSWORD_RESET) {
                return General::setResponse('SUCCESS', 'Password reset successfully.');
            } else {
                return General::setResponse('VALIDATION_ERROR', __($status));
            }
        } catch (Exception $e) {
            return General::setResponse('OTHER_ERROR', $e->getMessage());
        }
    }

    /**
     * Format user data to include business details with logo or blank object {} for individual users
     */
    public function formatUserData($user, bool $includeApiToken = false)
    {
        if (empty($user)) {
            return $user;
        }

        if (is_array($user)) {
            $userData = $user;
        } elseif ($user instanceof \Illuminate\Database\Eloquent\Model) {
            $userData = $user->toArray();
            if ($includeApiToken && isset($user->api_token) && ! isset($userData['api_token'])) {
                $userData['api_token'] = $user->api_token;
            }
            if ($includeApiToken && isset($user->device_token) && ! isset($userData['device_token'])) {
                $userData['device_token'] = $user->device_token;
            }
            if (isset($user->platform) && ! isset($userData['platform'])) {
                $userData['platform'] = $user->platform;
            }
        } else {
            $userData = (array) $user;
        }

        $businessId = ! empty($userData['business_id']) ? $userData['business_id'] : null;
        $businessObj = null;

        if (! empty($businessId)) {
            $businessObj = \App\Models\Business::find($businessId);
        }

        if ($businessObj) {
            $logoUrl = '';
            if (! empty($businessObj->logo)) {
                $logoUrl = asset('storage/business_logos/'.$businessObj->logo);
            }

            $userData['business'] = [
                'id' => $businessObj->id,
                'name' => $businessObj->name,
                'email' => $businessObj->email,
                'logo' => $logoUrl,
                'address' => $businessObj->address,
                'status' => $businessObj->status,
                'business_code' => $businessObj->business_code,
                'created_at' => $businessObj->created_at ? $businessObj->created_at->toDateTimeString() : null,
                'updated_at' => $businessObj->updated_at ? $businessObj->updated_at->toDateTimeString() : null,
            ];
        } else {
            $userData['business'] = new \stdClass;
        }

        if ($user instanceof \App\Models\User) {
            $userData['ai_profile_consent'] = $user->ai_profile_consent;
            $userData['ai_profile_consented_at'] = $user->ai_profile_consented_at?->toDateTimeString();
            $userData['ai_profile_consent_withdrawn_at'] = $user->ai_profile_consent_withdrawn_at?->toDateTimeString();
            $userData['must_prompt_ai_profile_consent'] = $user->mustPromptAiProfileConsent();
            $userData['privacy_policy_accepted_at'] = $user->privacy_policy_accepted_at?->toDateTimeString();
            $userData['privacy_policy_version'] = $user->privacy_policy_version;
        }

        return $userData;
    }

    /**
     * Join an existing authenticated individual user to a Business account using business_code.
     */
    public function JoinBusiness(array $postData): array
    {
        try {
            $user = Auth::user();
            if (! $user) {
                return General::setResponse('UNAUTHORIZED', 'User not authenticated.');
            }

            $requiredValidate = Validate::required($postData, ['business_code']);
            if ($requiredValidate->fails()) {
                return General::setResponse('VALIDATION_ERROR', $requiredValidate->errors()->first());
            }

            $businessCode = trim((string) $postData['business_code']);
            $business = Business::where('business_code', $businessCode)
                ->where('status', 1)
                ->first();

            if (! $business) {
                return General::setResponse('VALIDATION_ERROR', 'Invalid business code. Please check and try again.');
            }

            if (! empty($user->business_id)) {
                if ((int) $user->business_id === (int) $business->id) {
                    $isPending = in_array($user->status, ['pending', 2, '2'], true);
                    $userData = $this->formatUserData($user);
                    $userData['is_pending'] = $isPending;

                    $data = General::setResponse(
                        'SUCCESS',
                        $isPending
                            ? 'Your request to join this organization is pending administrator approval.'
                            : 'You are already linked to this organization.'
                    );
                    $data['data'] = $userData;

                    return $data;
                }

                return General::setResponse('VALIDATION_ERROR', 'You already belong to another organization.');
            }

            if (! $business->isSubscriptionActive()) {
                $resp = General::setResponse('VALIDATION_ERROR', "This organization's subscription is not active. Please contact your administrator.");
                $resp['code'] = 403;
                $resp['error_code'] = 'BUSINESS_SUBSCRIPTION_INACTIVE';

                return $resp;
            }

            $normalizedEmail = strtolower(trim((string) $user->email));
            $isEmployee = \App\Models\Employee::where('business_id', $business->id)
                ->whereRaw('LOWER(TRIM(email)) = ?', [$normalizedEmail])
                ->exists();

            if (! $isEmployee && $business->getRemainingQuota() <= 0) {
                return General::setResponse('VALIDATION_ERROR', 'Business quota is full. Please contact the business owner.');
            }

            $quotaService = app(\App\Services\QuotaService::class);
            $activeIndividualSub = $quotaService->getActiveSubscription($user);
            $hasActivePaidIndividualSub = $activeIndividualSub && $activeIndividualSub->plan && ! $activeIndividualSub->plan->isFree();

            if (array_key_exists('privacy_policy_accepted', $postData)
                && ! filter_var($postData['privacy_policy_accepted'], FILTER_VALIDATE_BOOLEAN)) {
                return General::setResponse('VALIDATION_ERROR', 'Please accept the privacy policy to register.');
            }

            if (filter_var($postData['privacy_policy_accepted'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                $postData['privacy_policy_accepted_at'] = now();
                $postData['privacy_policy_version'] = (string) ($postData['privacy_policy_version'] ?? config('consent.version', 'v1'));
            }

            DB::beginTransaction();

            $user->business_id = $business->id;
            $user->status = $isEmployee ? 'active' : 'pending';

            if ($isEmployee) {
                app(\App\Repositories\Api\UserSubscriptionsRepository::class)->cancelActiveFreePlans($user->id);
            } else {
                $user->api_token = null;
                $user->tokens()->delete();
            }

            $user->save();
            DB::commit();

            if (function_exists('logBusinessActivity')) {
                logBusinessActivity(
                    'Users',
                    $isEmployee ? 'Join (Auto-Approved)' : 'Join (Pending)',
                    $user->id,
                    "Existing user {$user->email} joined business via code {$business->business_code}",
                    null,
                    $business->id
                );
            }

            $userData = $this->formatUserData($user->fresh());
            $userData['is_pending'] = ! $isEmployee;
            $userData['has_active_individual_subscription'] = (bool) $hasActivePaidIndividualSub;

            $message = $isEmployee
                ? 'Successfully joined '.$business->name.'!'
                : 'Request submitted! Please wait for approval from the business administrator.';

            $data = General::setResponse('SUCCESS', $message);
            $data['data'] = $userData;

            return $data;
        } catch (Exception $e) {
            DB::rollBack();

            return General::setResponse('OTHER_ERROR', $e->getMessage());
        }
    }
}
