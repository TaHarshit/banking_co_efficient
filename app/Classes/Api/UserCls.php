<?php

namespace App\Classes\Api;

use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use App\Repositories\Api\UserRepository;
use App\Repositories\Api\SettingsRepository;
use Illuminate\Support\Facades\Storage;
use App\General\Validate;
use App\General\General;
use App\Repositories\Api\ProfileImageRepository;
use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\Auth;
use App\Models\Business;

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
            $requiredValidate = Validate::required($postData, array('name', 'username', 'email', 'password', 'device_token', 'platform'));
            if ($requiredValidate->fails()) {
                return General::setResponse('VALIDATION_ERROR', $requiredValidate->errors()->first());
            }

            $emailValidate = Validate::email($postData, array('email'));
            if ($emailValidate->fails()) {
                return General::setResponse('VALIDATION_ERROR', $emailValidate->errors()->first());
            }

            // Validate unique email
            $uniqueEmailValidate = Validate::unique($postData, array('email'));
            if ($uniqueEmailValidate->fails()) {
                return General::setResponse('VALIDATION_ERROR', $uniqueEmailValidate->errors()->first());
            }

            // Validate unique username
            $uniqueUsernameValidate = Validate::uniqueUsername($postData, array('username'));
            if ($uniqueUsernameValidate->fails()) {
                return General::setResponse('VALIDATION_ERROR', $uniqueUsernameValidate->errors()->first());
            }

            // Business association logic
            $businessId = null;
            $userStatus = 'active'; // Default status: 'active'=active, 'pending'=pending
            $isEmployee = false;

            if (!empty($postData['business_code'])) {
                // Validate business code
                $business = \App\Models\Business::where('business_code', $postData['business_code'])
                    ->where('status', 1)
                    ->first();

                if (!$business) {
                    return General::setResponse('VALIDATION_ERROR', 'Invalid business code. Please check and try again.');
                }

                $businessId = $business->id;

                // Check if email is in employees list
                $isEmployee = \App\Models\Employee::where('business_id', $business->id)
                    ->where('email', strtolower($postData['email']))
                    ->exists();

                // Restrict signup if not an employee and quota is full
                if (!$isEmployee && $business->getRemainingQuota() <= 0) {
                    return General::setResponse('VALIDATION_ERROR', 'Business quota is full. Please contact the business owner.');
                }

                // Set status based on employee check: 'active'=active, 'pending'=pending
                $userStatus = $isEmployee ? 'active' : 'pending';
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
                    \Illuminate\Support\Facades\Log::error('Failed to send signup welcome email: ' . $mailEx->getMessage());
                }

                // If user is pending (status=2), return success without login
                // if ($userStatus === 2) {
                //     $data = General::setResponse('SUCCESS', "Registration submitted! Please wait for approval from the business.");
                //     $data['data'] = [
                //         'status' => 'pending',
                //         'message' => 'Your account is pending approval from the business administrator.'
                //     ];
                //     return $data;
                // }

                if (Auth::attempt(['email' => $postData['email'], 'password' => $postData['password']], false)) {
                    // if (Auth::user()->status == 'active') {

                    DB::beginTransaction();
                    $user = $this->UserRep->GetUser(Auth::user()->id);
                    if ($postData['device_token'] != "") {
                        $this->UserRep->UpdateDeviceToken($postData['device_token'], $postData['platform'], $user->id);
                    }

                    $token                      = $user->createToken(env('API_KEY', ''))->accessToken;
                    $user['api_token']          = $token->token;
                    $user['device_token']       = $postData['device_token'];
                    $user['platform']           = $postData['platform'];

                    $this->UserRep->UpdateApiToken($token->token, $user->id);

                    DB::commit();

                    $data = General::setResponse('SUCCESS', "You have successfully signed up!");
                    $data['data'] = $this->formatUserData($user);
                    return $data;
                    // } else {
                    //     return General::setResponse('VALIDATION_ERROR', 'Your account is inactive please contact to admin.');
                    // }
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
            $requiredValidate = Validate::required($postData, array('email', 'password'));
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

                if (!in_array($userStatus, ['active', 1, '1'], false)) {
                    Auth::logout();
                    return General::setResponse('VALIDATION_ERROR', 'Your account is inactive please contact to admin.');
                }

                DB::beginTransaction();
                $user = $this->UserRep->GetUser(Auth::user()->id);

                $deviceToken = $postData['device_token'] ?? '';
                $platform    = $postData['platform'] ?? '';

                if ($deviceToken !== "") {
                    $this->UserRep->UpdateDeviceToken($deviceToken, $platform, $user->id);
                }
                // $user->tokens()->delete();

                $token                      = $user->createToken(env('API_KEY', ''))->accessToken;

                $user['api_token']          = $token->token;
                $user['device_token']       = $deviceToken;
                $user['platform']           = $platform;

                unset($user['profile_images']);

                $this->UserRep->UpdateApiToken($token->token, $user->id);

                DB::commit();

                $data = General::setResponse('SUCCESS', "You have successfully login!");
                $data['data'] = $this->formatUserData($user);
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
            $requiredValidate = Validate::required($postData, array('email'));
            if ($requiredValidate->fails()) {
                return General::setResponse('VALIDATION_ERROR', $requiredValidate->errors()->first());
            }

            DB::beginTransaction();
            $user = $this->UserRep->GetUserBySocialId($postData['apple_id'], $postData['google_id'], $postData['email']);


            if (!empty($user)) {
                if ($user->status == 'active') {

                    // if($postData['user_type']!=$user->user_type){

                    //     return General::setResponse('VALIDATION_ERROR', 'Email is registered for the role other than your selected role.');
                    // }

                    $token                  = $user->createToken(env('API_KEY', ''))->accessToken;
                    //  $profile_image          = General::checkImage($user->profile_image, 'user');
                    $user['api_token']      = $token->token;
                    //   $user['profile_image']  = $profile_image;

                    $this->UserRep->UpdateApiToken($token->token, $user->id);
                    if ($postData['apple_id'] != "") {
                        $this->UserRep->UpdateSocialId('apple_id', $postData['apple_id'], $user->id);
                        $user['apple_id'] = $postData['apple_id'];
                    }
                    if ($postData['google_id'] != "") {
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
                $result = array("id" => "", "user_type" => "", "name" => "", "surname" => "", "email" => "", "phone_no" => "", "address" => "", "description" => "", "qualifications" => "", "profile_image" => "", "category_id" => "", "sub_category_id" => "", "apple_id" => "", "device_token" => "", "email_verified_at" => "", "status" => "", "created_at" => "", "updated_at" => "", "deleted_at" => "", "token" => "");
            }
            DB::commit();

            $data = General::setResponse('SUCCESS', "You have successfully login!");
            $data['data'] = $this->formatUserData($result);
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

            $data = General::setResponse('SUCCESS', "Status get successfully.");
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
            $requiredValidate = Validate::required($postData, array('user_id'));
            if ($requiredValidate->fails()) {
                return General::setResponse('VALIDATION_ERROR', $requiredValidate->errors()->first());
            }

            $user = $this->UserRep->GetUser($postData['user_id']);

            if (!empty($user)) {

                $data = General::setResponse('SUCCESS', "Profile get successfully.");
                $data['data'] = $this->formatUserData($user);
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

            $requiredValidate = Validate::required($postData, array('email'));
            if ($requiredValidate->fails()) {
                return General::setResponse('VALIDATION_ERROR', $requiredValidate->errors()->first());
            }

            $emailValidate = Validate::email($postData, array('email'));
            if ($emailValidate->fails()) {
                return General::setResponse('VALIDATION_ERROR', $emailValidate->errors()->first());
            }

            $user = $this->UserRep->GetUserByEmail($postData['email']);
            if (!empty($user)) {

                $status = Password::sendResetLink(array("email" => $postData['email']));

                if ($status === Password::RESET_LINK_SENT) {
                    $data = General::setResponse('SUCCESS', "We have emailed your password reset link!");
                    $data['data'] = array();
                    return $data;
                } else {
                    return General::setResponse('VALIDATION_ERROR', 'Please wait before retrying.');
                }
            } else {
                return General::setResponse('VALIDATION_ERROR', 'User not found with this email address!');
            }
        } catch (Exception $e) {
            return General::setResponse('OTHER_ERROR', $e->getMessage());
        }
    }

    public function ChangePassword($postData)
    {

        try {

            $requiredValidate = Validate::required($postData, array('new_password'));
            if ($requiredValidate->fails()) {
                return General::setResponse('VALIDATION_ERROR', $requiredValidate->errors()->first());
            }

            // if(!Hash::check($postData['old_password'], Auth::user()->password)){
            //     return General::setResponse('VALIDATION_ERROR', "Old Password Doesn't match!");
            // }

            $res    = $this->UserRep->ChangePassword($postData['new_password']);
            $data   = General::setResponse('SUCCESS', "Password changed successfully.");
            $data['data'] = array();
            return $data;
        } catch (Exception $e) {
            return General::setResponse('OTHER_ERROR', $e->getMessage());
        }
    }

    public function GetSetting($postData = [], $request = null)
    {
        try {
            $response = $this->SettingRep->GetSettings(1);

            // Determine if a business is specified or authenticated
            $business = null;

            // 1. Check if business_code is in request or postData
            $businessCode = $request ? ($request->header('business_code') ?? $request->header('business-code') ?? $request->input('business_code')) : ($postData['business_code'] ?? null);
            if (!empty($businessCode)) {
                $business = Business::where('business_code', $businessCode)->first();
            }

            // 2. Check if business_id is explicitly passed in request or postData
            if (!$business) {
                $businessId = $request ? ($request->header('business_id') ?? $request->header('business-id') ?? $request->input('business_id')) : ($postData['business_id'] ?? null);
                if (!empty($businessId)) {
                    $business = Business::find($businessId);
                }
            }

            // 3. Check if user is authenticated (e.g. via token or api guard)
            if (!$business) {
                $user = Auth::guard('api')->user() ?? Auth::user();
                if ($user && !empty($user->business_id)) {
                    $business = Business::find($user->business_id);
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

            $data   = General::setResponse('SUCCESS', "Setting Get successfully.");
            $data['data'] = $response;
            return $data;
        } catch (Exception $e) {
            return General::setResponse('OTHER_ERROR', $e->getMessage());
        }
    }

    public function CompleteProfile($postData, $request)
    {
        try {

            if (!empty($postData['dob'])) {
                $datedValidate = Validate::dateformat($postData, array('dob'), "Y-m-d");
                if ($datedValidate->fails()) {
                    return General::setResponse('VALIDATION_ERROR', $datedValidate->errors()->first());
                }
            }

            $UserObj = $this->UserRep->GetUser(Auth::user()->id);

            $update_profile = [
                'name'                   => isset($postData['name']) ? $postData['name'] : $UserObj->name,
                'surname'                => isset($postData['surname']) ? $postData['surname'] : $UserObj->surname,
                'country_code'           => isset($postData['country_code']) ? $postData['country_code'] : $UserObj->country_code,
                'phone_no'               => isset($postData['phone_no']) ? $postData['phone_no'] : $UserObj->phone_no,
                'job_title'              => isset($postData['job_title']) ? $postData['job_title'] : $UserObj->job_title,
                'institution'            => isset($postData['institution']) ? $postData['institution'] : $UserObj->institution,
                'department'             => isset($postData['department']) ? $postData['department'] : $UserObj->department,
                'year_of_experience'     => isset($postData['year_of_experience']) ? $postData['year_of_experience'] : $UserObj->year_of_experience,
            ];

            DB::beginTransaction();
            $response = $this->UserRep->CompleteProfile($update_profile, Auth::user()->id);
            DB::commit();

            $userObj = $this->UserRep->GetUser(Auth::user()->id);

            $data = General::setResponse('SUCCESS', "Data updated successfully.");
            $data['data'] = $this->formatUserData($userObj);
            return $data;
        } catch (Exception $e) {
            return General::setResponse('OTHER_ERROR', $e->getMessage());
        }
    }

    public function UpdateProfileImages($postData, $request)
    {
        try {

            $Image_ids = auth()->user()->profile_images->pluck('id');

            $deleteImages = $this->ProfileImgRep->DeleteOldImages($Image_ids);

            $ProfileImage = "";

            if (!empty($request->file('profile_image'))) {

                foreach (auth()->user()->profile_images as $key => $profile) {
                    if (Storage::exists('public/profile_image/' . $profile->profile_image)) {
                        Storage::delete('public/profile_image/' . $profile->profile_image);
                    }
                }

                foreach ($request->file('profile_image') as $key => $file) {
                    $ProfileImage   = rand() . time() . '.' . $file->getClientOriginalExtension();
                    $ProfileStore   = $this->ProfileImgRep->StoreProfileImage(auth()->user()->id, $ProfileImage);
                    if ($ProfileStore) {
                        $file->storeAs('public/profile_image', $ProfileImage);
                    }
                }
            }

            $profile_image              = [];

            $user = $this->UserRep->GetUser(Auth::user()->id);

            foreach ($user->profile_images as $key => $profile) {
                $pro = General::checkImage($profile->profile_image, 'user');
                $profile_image[] = $pro;
            }

            $data   = General::setResponse('SUCCESS', "Images Updated successfully.");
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
            $user->device_token = null;
            $user->platform = null;
            $user->save();
            $user->tokens()->delete();
            $data = General::setResponse('SUCCESS', "User logged out successfully.");
            return $data;
        } catch (Exception $e) {
            return General::setResponse('OTHER_ERROR', $e->getMessage());
        }
    }


    public function DeleteAccount()
    {
        try {
            $user = auth()->user();

            if (!$user) {
                return General::setResponse('UNAUTHORIZED', "User not authenticated.");
            }

            // Remove the associated employee record to free up the business quota
            if ($user->business_id) {
                \App\Models\Employee::where('business_id', $user->business_id)
                    ->where('email', strtolower($user->email))
                    ->delete();
            }

            // Invalidate sessions and tokens
            \Illuminate\Support\Facades\DB::table('sessions')->where('user_id', $user->id)->delete();
            $user->tokens()->delete();

            // Delete physical profile image from storage if exists
            if (!empty($user->profile_image) && \Illuminate\Support\Facades\Storage::exists('public/profile_image/' . $user->profile_image)) {
                \Illuminate\Support\Facades\Storage::delete('public/profile_image/' . $user->profile_image);
            }

            // Anonymize any activity log entries referencing this user before clearing PII
            \App\Services\ActivityLogAnonymizer::anonymize(
                $user->email,
                trim(($user->name ?? '') . ' ' . ($user->surname ?? '')),
                (int) $user->id
            );

            // GDPR Option A: Purge user's personal related records
            \App\Models\ChatHistory::where('user_id', $user->id)->delete();
            \App\Models\ChatSession::where('user_id', $user->id)->delete();

            $caseIds = \App\Models\ClientCase::where('user_id', $user->id)->pluck('id');
            if ($caseIds->isNotEmpty()) {
                \App\Models\AiJob::whereIn('case_id', $caseIds)->delete();
            }
            \App\Models\AiJob::where('user_id', $user->id)->delete();
            \App\Models\ClientCase::where('user_id', $user->id)->delete();
            \App\Models\Client::where('user_id', $user->id)->delete();

            \App\Models\UserResponse::where('user_id', $user->id)->delete();
            \App\Models\SkillAssessmentExam::where('user_id', $user->id)->delete();
            \App\Models\Notification::where('user_id', $user->id)->delete();

            if (\Illuminate\Support\Facades\Schema::hasTable('book_access_logs')) {
                \Illuminate\Support\Facades\DB::table('book_access_logs')->where('user_id', $user->id)->delete();
            }

            // Detach user from subscription records to preserve financial records while removing personal linkage
            \App\Models\UserSubscriptions::where('user_id', $user->id)->update(['user_id' => null]);

            $timestamp = time();
            $uniqueId  = \Illuminate\Support\Str::random(8);

            // Fully anonymized unique email - removes all personal data from email column
            $deletedEmail = 'deleted_' . $timestamp . '_' . $uniqueId . '@deleted.local';

            $delete = [
                'name'          => 'deleted_user',
                'surname'       => null,
                'email'         => $deletedEmail,
                'username'      => null,
                'phone_no'      => null,
                'dob'           => null,
                'country_code'  => null,
                'apple_id'      => null,
                'google_id'     => null,
                'job_title'     => null,
                'institution'   => null,
                'department'    => null,
                'year_of_experience' => null,
                'password'      => \Illuminate\Support\Facades\Hash::make(\Illuminate\Support\Str::random(32)),
                'remember_token'=> null,
                'profile_image' => null,
                'device_token'  => null,
                'api_token'     => null,
                'business_id'   => null,
                'status'        => 'deleted',
            ];

            $this->UserRep->DeleteAccount($delete);

            $data = General::setResponse('SUCCESS', "User deleted successfully.");
            $data['data'] = (object)[];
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
                $user->save();
            });

            if ($status == Password::PASSWORD_RESET) {
                return General::setResponse('SUCCESS', "Password reset successfully.");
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
    public function formatUserData($user)
    {
        if (empty($user)) {
            return $user;
        }

        if (is_array($user)) {
            $userData = $user;
        } elseif ($user instanceof \Illuminate\Database\Eloquent\Model) {
            $userData = $user->toArray();
            if (isset($user->api_token) && !isset($userData['api_token'])) {
                $userData['api_token'] = $user->api_token;
            }
            if (isset($user->device_token) && !isset($userData['device_token'])) {
                $userData['device_token'] = $user->device_token;
            }
            if (isset($user->platform) && !isset($userData['platform'])) {
                $userData['platform'] = $user->platform;
            }
        } else {
            $userData = (array) $user;
        }

        $businessId = !empty($userData['business_id']) ? $userData['business_id'] : null;
        $businessObj = null;

        if (!empty($businessId)) {
            $businessObj = \App\Models\Business::find($businessId);
        }

        if ($businessObj) {
            $logoUrl = '';
            if (!empty($businessObj->logo)) {
                $logoUrl = asset('storage/business_logos/' . $businessObj->logo);
            }

            $userData['business'] = [
                'id'            => $businessObj->id,
                'name'          => $businessObj->name,
                'email'         => $businessObj->email,
                'logo'          => $logoUrl,
                'address'       => $businessObj->address,
                'status'        => $businessObj->status,
                'business_code' => $businessObj->business_code,
                'created_at'    => $businessObj->created_at ? $businessObj->created_at->toDateTimeString() : null,
                'updated_at'    => $businessObj->updated_at ? $businessObj->updated_at->toDateTimeString() : null,
            ];
        } else {
            $userData['business'] = new \stdClass();
        }

        if ($user instanceof \App\Models\User) {
            $userData['ai_profile_consent'] = $user->ai_profile_consent;
            $userData['ai_profile_consented_at'] = $user->ai_profile_consented_at?->toDateTimeString();
            $userData['ai_profile_consent_withdrawn_at'] = $user->ai_profile_consent_withdrawn_at?->toDateTimeString();
            $userData['must_prompt_ai_profile_consent'] = $user->mustPromptAiProfileConsent();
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
                ? 'Successfully joined ' . $business->name . '!'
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
