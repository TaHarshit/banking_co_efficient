<?php

namespace App\Repositories\Admin;

use App\Models\Business;
use App\Repositories\BaseRepository;
use Illuminate\Support\Facades\Storage;

class BusinessRepository extends BaseRepository
{
    public function model()
    {
        return Business::class;
    }

    public function GetBusinesses()
    {
        return $this->model->orderBy('created_at', 'desc')->get();
    }

    public function GetBusiness($id)
    {
        return $this->model->find($id);
    }

    public function GetBusinessByEmail($email)
    {
        return $this->model->where('email', $email)->first();
    }

    public function GetBusinessByToken($token)
    {
        $hashedToken = hash('sha256', (string) $token);

        return $this->model
            ->where(function ($query) use ($hashedToken, $token) {
                $query->where('password_setup_token', $hashedToken)
                    ->orWhere('password_setup_token', $token);
            })
            ->where('password_setup_token_expires_at', '>', now())
            ->first();
    }

    public function StoreBusiness($name, $email, $logo, $address, $status, $id, $subscriptionData = [], $contactEmail = null)
    {
        $data = [];
        $data['name'] = $name;
        $data['email'] = $email;
        $data['address'] = $address;
        $data['status'] = $status;

        if ($contactEmail !== null) {
            $data['contact_email'] = ! empty($contactEmail) ? $contactEmail : null;
        }

        // Subscription & Quota fields
        if (array_key_exists('plan_id', $subscriptionData)) {
            $data['plan_id'] = ! empty($subscriptionData['plan_id']) ? $subscriptionData['plan_id'] : null;
        }
        if (array_key_exists('subscription_start_date', $subscriptionData)) {
            $data['subscription_start_date'] = ! empty($subscriptionData['subscription_start_date']) ? $subscriptionData['subscription_start_date'] : null;
        }
        if (array_key_exists('subscription_end_date', $subscriptionData)) {
            $data['subscription_end_date'] = ! empty($subscriptionData['subscription_end_date']) ? $subscriptionData['subscription_end_date'] : null;
        }
        if (array_key_exists('user_quota', $subscriptionData)) {
            $data['user_quota'] = isset($subscriptionData['user_quota']) ? (int) $subscriptionData['user_quota'] : 0;
        }
        if (array_key_exists('analyses_quota', $subscriptionData)) {
            $data['analyses_quota'] = $subscriptionData['analyses_quota'] !== null && $subscriptionData['analyses_quota'] !== ''
                ? (int) $subscriptionData['analyses_quota']
                : null;
        }
        if (array_key_exists('questions_quota', $subscriptionData)) {
            $data['questions_quota'] = $subscriptionData['questions_quota'] !== null && $subscriptionData['questions_quota'] !== ''
                ? (int) $subscriptionData['questions_quota']
                : null;
        }
        if (array_key_exists('recharge_analyses_total', $subscriptionData)) {
            $data['recharge_analyses_total'] = isset($subscriptionData['recharge_analyses_total']) ? (int) $subscriptionData['recharge_analyses_total'] : 0;
        }
        if (array_key_exists('recharge_questions_total', $subscriptionData)) {
            $data['recharge_questions_total'] = isset($subscriptionData['recharge_questions_total']) ? (int) $subscriptionData['recharge_questions_total'] : 0;
        }
        if (array_key_exists('is_pilot', $subscriptionData)) {
            $data['is_pilot'] = (bool) $subscriptionData['is_pilot'];
        }
        if (! empty($data['plan_id']) && ($data['analyses_quota'] === null || $data['questions_quota'] === null)) {
            $planObj = \App\Models\Plans::find($data['plan_id']);
            if ($planObj) {
                if (($data['analyses_quota'] ?? null) === null) {
                    $data['analyses_quota'] = (int) ($planObj->analyses_quota ?? 0);
                }
                if (($data['questions_quota'] ?? null) === null) {
                    $data['questions_quota'] = (int) ($planObj->questions_quota ?? 0);
                }
            }
        }
        $data['analyses_quota'] = (int) ($data['analyses_quota'] ?? 0);
        $data['questions_quota'] = (int) ($data['questions_quota'] ?? 0);

        if (! empty($subscriptionData['reset_usage']) && $id > 0) {
            $data['analyses_used'] = 0;
            $data['questions_used'] = 0;
            $data['recharge_analyses_used'] = 0;
            $data['recharge_questions_used'] = 0;
        }
        if (array_key_exists('payment_mode', $subscriptionData)) {
            $data['payment_mode'] = ! empty($subscriptionData['payment_mode']) ? $subscriptionData['payment_mode'] : 'cash';
        }
        if (array_key_exists('payment_notes', $subscriptionData)) {
            $data['payment_notes'] = $subscriptionData['payment_notes'] ?? null;
        }

        // Handle logo upload
        if (! empty($logo)) {
            if ($id > 0) {
                $oldBusiness = $this->GetBusiness($id);
                if ($oldBusiness && $oldBusiness->logo && Storage::exists('public/business_logos/'.$oldBusiness->logo)) {
                    Storage::delete('public/business_logos/'.$oldBusiness->logo);
                }
            }

            $logoName = rand().time().'.'.$logo->getClientOriginalExtension();
            $logo->storeAs('public/business_logos', $logoName);
            $data['logo'] = $logoName;
        } else {
            if ($id > 0) {
                $businessObj = $this->GetBusiness($id);
                $data['logo'] = $businessObj->logo ?? null;
            }
        }

        if ($id > 0) {
            $update = $this->model->where('id', $id)->update($data);
            if ($update) {
                logAdminActivity('Business', 'Update', $id, "Updated business: $name", $data);

                // Record subscription history if plan and dates provided
                if (! empty($data['plan_id']) && ! empty($data['subscription_end_date'])) {
                    \App\Models\UserSubscriptions::create([
                        'business_id' => $id,
                        'user_name' => $data['name'],
                        'user_email' => $data['email'],
                        'plan_id' => $data['plan_id'],
                        'purchase_from' => $data['payment_mode'] ?? 'cash',
                        'subscription_start_date' => $data['subscription_start_date'] ?? now(),
                        'subscription_end_date' => $data['subscription_end_date'],
                        'user_quota' => $data['user_quota'] ?? 0,
                        'analyses_quota' => $data['analyses_quota'] ?? 0,
                        'questions_quota' => $data['questions_quota'] ?? 0,
                        'status' => 1,
                        'notes' => $data['payment_notes'] ?? null,
                    ]);
                }
            }

            return $update;
        } else {
            $business = $this->model->create($data);
            if ($business) {
                logAdminActivity('Business', 'Add', $business->id, "Added new business: $name", $data);

                // Record subscription history if plan and dates provided
                if (! empty($data['plan_id']) && ! empty($data['subscription_end_date'])) {
                    \App\Models\UserSubscriptions::create([
                        'business_id' => $business->id,
                        'user_name' => $data['name'],
                        'user_email' => $data['email'],
                        'plan_id' => $data['plan_id'],
                        'purchase_from' => $data['payment_mode'] ?? 'cash',
                        'subscription_start_date' => $data['subscription_start_date'] ?? now(),
                        'subscription_end_date' => $data['subscription_end_date'],
                        'user_quota' => $data['user_quota'] ?? 0,
                        'analyses_quota' => $data['analyses_quota'] ?? 0,
                        'questions_quota' => $data['questions_quota'] ?? 0,
                        'status' => 1,
                        'notes' => $data['payment_notes'] ?? null,
                    ]);
                }
            }

            return $business;
        }
    }

    public function SetupPassword($token, $password)
    {
        $business = $this->GetBusinessByToken($token);

        if (! $business) {
            return false;
        }

        $business->password = $password;
        $business->password_setup_token = null;
        $business->password_setup_token_expires_at = null;
        $business->save();

        return $business;
    }

    public function ChangeStatus($id, $status)
    {
        $update = $this->model->where('id', $id)->update(['status' => $status]);
        if ($update) {
            if ((int) $status === 1) {
                \Illuminate\Support\Facades\Cache::forget("revoked_business_{$id}");
            } else {
                \Illuminate\Support\Facades\Cache::put("revoked_business_{$id}", true, now()->addDays(7));
            }
            $statusText = $status == 1 ? 'Active' : 'Inactive';
            logAdminActivity('Business', 'Status Change', $id, "Changed business status to: $statusText");
        }

        return $update;
    }

    public function DeleteBusiness($id)
    {
        $business = $this->GetBusiness($id);
        $name = $business ? $business->name : null;
        $email = $business ? $business->email : null;
        $contactEmail = $business ? $business->contact_email : null;

        if ($business && $business->logo && Storage::exists('public/business_logos/'.$business->logo)) {
            Storage::delete('public/business_logos/'.$business->logo);
        }

        $delete = $this->model->where('id', $id)->delete();
        if ($delete) {
            \Illuminate\Support\Facades\Cache::put("revoked_business_{$id}", true, now()->addDays(7));
            app(\App\Services\GdprErasureService::class)->anonymizeBusinessRecords(
                (int) $id,
                $name,
                $email,
                $contactEmail
            );
            logAdminActivity('Business', 'Delete', $id, "Deleted business #{$id}");
        }

        return $delete;
    }
}
