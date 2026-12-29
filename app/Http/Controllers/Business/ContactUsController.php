<?php

namespace App\Http\Controllers\Business;

use App\Http\Controllers\Controller;
use App\Repositories\Business\ContactUsRepository;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\Validator;

class ContactUsController extends Controller
{
    protected $ContactUsRep;

    public function __construct(ContactUsRepository $ContactUsRep)
    {
        $this->ContactUsRep = $ContactUsRep;
    }

    public function Index()
    {
        $data = $this->ContactUsRep->GetContacts();
        return view('business.contacts.manage', ['data' => $data, 'page_name' => __('messages.contact_negomaster')]);
    }

    public function Send(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'subject' => 'required|string|max:255',
            'message' => 'required|string|max:5000',
        ]);

        if ($validator->fails()) {
            return redirect()->back()->withErrors($validator)->withInput();
        }

        $business = \Illuminate\Support\Facades\Auth::guard('business')->user();
        $contact = $this->ContactUsRep->CreateBankMessage(
            (int) $business->id,
            $business->name,
            $business->email,
            trim($request->subject),
            trim($request->message)
        );

        try {
            $centralSupportEmail = config('mail.support_address', 'support@negomaster.ch');
            \Illuminate\Support\Facades\Mail::to($centralSupportEmail)->send(
                new \App\Mail\ContactUsNotification([
                    'name' => $business->name,
                    'email' => $business->email,
                    'subject' => $contact->subject,
                    'message' => $contact->message,
                    'business_name' => $business->name,
                    'business_code' => $business->business_code,
                    'routing_type' => 'central_support',
                    'sender_type' => 'bank_admin',
                ])
            );
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('Failed to send bank contact email to NegoMaster: ' . $e->getMessage());
        }

        logBusinessActivity('Contact Us', 'Send', $contact->id, "Sent message to NegoMaster: {$contact->subject}", null, $business->id);

        Session::flash('message', __('messages.contact_sent_to_negomaster'));
        Session::flash('icon', 'success');

        return redirect()->route('business.contacts');
    }

    public function ViewContact($id)
    {
        $data = $this->ContactUsRep->GetContact($id);
        if (!$data) {
            return redirect()->route('business.contacts')->with('error', 'Contact request not found.');
        }
        return view('business.contacts.view', ['data' => $data, 'page_name' => 'View Contact Request']);
    }

    public function Reply(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'reply' => 'required',
        ]);

        if ($validator->fails()) {
            return redirect()->back()->withErrors($validator)->withInput();
        }

        // We are passing 0 or null as replied_by because of FK constraint to users table logic discussed in repository
        $this->ContactUsRep->ReplyContact($id, $request->reply, null);

        $contact = $this->ContactUsRep->GetContact($id);
        $businessId = \Illuminate\Support\Facades\Auth::guard('business')->id();
        logBusinessActivity('Contact Us', 'Reply', $id, "Replied to contact request from: " . ($contact ? "{$contact->name} ({$contact->email})" : "ID: $id"), ['subject' => $contact->subject ?? '', 'reply' => $request->reply], $businessId);

        // Send email to the user with the reply content
        try {
            if ($contact && !empty($contact->email)) {
                $data = [
                    'name' => $contact->name,
                    'subject' => $contact->subject,
                    'original_message' => $contact->message,
                    'reply' => $request->reply,
                ];

                \Illuminate\Support\Facades\Mail::to($contact->email)->send(
                    new \App\Mail\DailyMail(
                        'Re: ' . $contact->subject . ' - ' . config('app.name'),
                        'emails.contact-reply',
                        $data
                    )
                );
            }
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('Failed to send contact reply email from business: ' . $e->getMessage());
        }

        Session::flash('message', 'Reply sent successfully.');
        Session::flash('icon', 'success');

        return redirect()->route('business.contacts.view', $id);
    }

    public function Delete($id)
    {
        $businessId = \Illuminate\Support\Facades\Auth::guard('business')->id();
        $contact = $this->ContactUsRep->GetContact($id);
        $name = $contact ? "{$contact->name} ({$contact->email})" : "ID: $id";

        $this->ContactUsRep->DeleteContact($id);

        logBusinessActivity('Contact Us', 'Delete', $id, "Deleted contact request from: {$name}", null, $businessId);

        Session::flash('message', 'Contact request deleted successfully.');
        Session::flash('icon', 'success');
        return redirect()->route('business.contacts');
    }
}

