<?php

if (! function_exists('config_path')) {

    /**
     * Get the configuration path.
     *
     * @param  string  $path
     * @return string
     */
    function config_path($path = '')
    {
        return app()->basePath().'/config'.($path ? '/'.$path : $path);
    }

}

if (! function_exists('public_path')) {
    /**
     * Return the path to public dir
     *
     * @param  null  $path
     * @return string
     */
    function public_path($path = null)
    {
        return rtrim(app()->basePath('public/'.$path), '/');
    }
}

if (! function_exists('redactSensitiveData')) {
    function redactSensitiveData(mixed $value): mixed
    {
        $sensitiveKeys = [
            'password',
            'old_password',
            'new_password',
            'password_confirmation',
            'token',
            'api_token',
            'access_token',
            'refresh_token',
            'device_token',
            'authorization',
            'api-key',
            'api_key',
            'cookie',
            'set-cookie',
            'x-service-token',
            'receipt_id',
            'purchase_token',
            'signed_transaction',
            'signed_transaction_info',
            'signed_payload',
            'signature',
            'mfa_secret',
            'secret',
            'code',
        ];

        if (! is_array($value)) {
            return $value;
        }

        $cleaned = [];
        foreach ($value as $k => $v) {
            if (is_string($k) && in_array(strtolower($k), $sensitiveKeys, true)) {
                $cleaned[$k] = '[REDACTED]';
            } elseif (is_array($v)) {
                $cleaned[$k] = redactSensitiveData($v);
            } else {
                $cleaned[$k] = $v;
            }
        }

        return $cleaned;
    }
}

if (! function_exists('sanitizeSpreadsheetCell')) {
    /**
     * Neutralize CSV/Excel formula injection payloads on exported cell values.
     */
    function sanitizeSpreadsheetCell(mixed $value): mixed
    {
        if (! is_string($value)) {
            return $value;
        }

        if ($value !== '' && preg_match('/^[=+\-@\t\r]/', $value)) {
            return "'".$value;
        }

        return $value;
    }
}

if (! function_exists('addLog')) {
    function addLog($request = '', $response = '')
    {
        if (! $request instanceof \Illuminate\Http\Request) {
            $request = request();
        }

        $statusCode = is_array($response) ? (int) ($response['code'] ?? 200) : 200;
        // Prevent unauthenticated probe floods from filling logs
        if (! auth()->guard('api')->check() && in_array($statusCode, [400, 401, 403], true)) {
            return;
        }

        \Illuminate\Support\Facades\Log::channel('daily')->info('API Audit Log', [
            'method' => $request->method(),
            'path' => $request->path(),
            'status' => $statusCode,
            'user_id' => auth()->guard('api')->id(),
            'query' => redactSensitiveData($request->query()),
            'headers' => redactSensitiveData(collect($request->headers->all())->only(['platform', 'accept-language', 'content-type'])->toArray()),
        ]);
    }
}

if (! function_exists('buildTree')) {

    function buildTree(array $elements, $parentId = 0)
    {

        $branch = [];

        foreach ($elements as $element) {
            if ($element->parentId == $parentId) {
                $children = buildTree($elements, $element->id);
                if ($children) {
                    $element->subMenu = $children;
                }
                $branch[] = $element;
            }
        }
        /*foreach ($elements as $element) {
            if ($element['parentId'] == $parentId) {
                $children = buildTree($elements, $element['id']);
                if ($children) {
                    $element['subMenu'] = $children;
                }
                $branch[] = $element;
            }
        }*/

        return $branch;
    }
}

if (! function_exists('setResponse')) {

    /**
     * This function is used to set response content and response code
     */
    function setResponse($type, $message = '', $result = '')
    {
        $successFlag = false;
        $requestHeader = app('Illuminate\Http\Request');
        switch (strtoupper($type)) {
            case 'SUCCESS':
                $code = 200;
                $successFlag = true;
                break;
            case 'NO_CONTENT':
                $code = 204;
                $message = 'No data found';
                break;
            case 'VALIDATION_ERROR':
                $code = 422;
                break;
            case 'BAD_REQUEST':
                $code = 400;
                break;
            case 'OTHER_ERROR':
                $code = 423;
                break;
            case 'FORBIDDEN':
                $code = 403;
                break;
            case 'UNAUTHORIZED':
                $code = 401;
                break;
            case 'NOT_FOUND':
                $code = 404;
                break;
            case 'NOT_ACCEPTABLE':
                $code = 406;
                break;
            case 'BAD_REQUEST':
                $code = 400;
                break;
            default:
                break;
        }

        $data = ['code' => $code, 'message' => $message];
        if (! empty($result)) {
            $data['result'] = $result;
        }

        /*if ($requestHeader->has('expiry_time')) {
            $response['expiry_time'] = date("Y-m-d H:i:s", strtotime($requestHeader->expiry_time));
        }*/
        // $data['response'] = $response;
        return $data;
    }

}

if (! function_exists('get_response')) {
    function get_response($request, $response)
    {
        $code = $response['code'];
        unset($response['code']);
        addLog($request, $response);

        return response($response, $code);
    }
}

if (! function_exists('GetImage')) {
    function GetImage($file_name, $file_path)
    {
        if ($file_name) {
            return asset('public/storage/'.$file_path.'/'.$file_name);
        } else {
            return asset('public/no-image.png');
        }
    }
}

if (! function_exists('SingleImageUpload')) {
    function SingleImageUpload($file, $folderName)
    {
        $file_name = rand().time().'.'.$file->getClientOriginalExtension();
        $file->move(public_path('uploads/'.$folderName), $file_name);

        return $file_name;
    }
}

if (! function_exists('SingleImageRemove')) {
    function SingleImageRemove($file_name, $folderName)
    {
        Storage::disk('uploads')->delete($file_path.'/'.$file_name);

        return true;
    }
}
if (! function_exists('logAdminActivity')) {
    /**
     * Log admin activity
     *
     * @param  string  $module
     * @param  string  $action
     * @param  int|null  $moduleId
     * @param  string|null  $description
     * @param  array|null  $data
     */
    function logAdminActivity($module, $action, $moduleId = null, $description = null, $data = null)
    {
        try {
            $adminId = auth()->check() ? auth()->id() : null;

            // Log only if it's an admin (user_type 1)
            // Or if you want to log all auth users actions in admin panel

            \App\Models\AdminActivityLog::create([
                'admin_id' => $adminId,
                'module' => $module,
                'action' => $action,
                'module_id' => $moduleId,
                'description' => $description,
                'data' => $data,
                'ip_address' => request()->ip(),
            ]);
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('Failed to log admin activity: '.$e->getMessage());
        }
    }
}

if (! function_exists('logBusinessActivity')) {
    /**
     * Log business/bank activity strictly scoped to their business
     *
     * @param  string  $module
     * @param  string  $action
     * @param  int|null  $moduleId
     * @param  string|null  $description
     * @param  array|null  $data
     * @param  int|null  $businessId
     */
    function logBusinessActivity($module, $action, $moduleId = null, $description = null, $data = null, $businessId = null)
    {
        try {
            $business = auth()->guard('business')->user();
            $targetBusinessId = $businessId ?? ($business ? $business->id : null);

            if (! $targetBusinessId) {
                return;
            }

            if (session('business_role') === 'manager' && session('manager_id')) {
                $actorId = (int) session('manager_id');
                $actorName = session('manager_name') ?: ($business ? $business->name : 'Bank Manager');
            } else {
                $actorId = $business ? $business->id : null;
                $actorName = $business ? $business->name : null;
            }

            \App\Models\BusinessActivityLog::create([
                'business_id' => $targetBusinessId,
                'actor_id' => $actorId,
                'actor_name' => $actorName,
                'module' => $module,
                'action' => $action,
                'module_id' => $moduleId,
                'description' => $description,
                'data' => $data,
                'ip_address' => request()->ip(),
            ]);
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('Failed to log business activity: '.$e->getMessage());
        }
    }
}
