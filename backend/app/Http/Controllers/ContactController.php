<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use App\Mail\ContactMessageMail;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class ContactController extends Controller
{
    public function send(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:80'],
            'email' => ['required', 'email', 'max:120'],
            'comment' => ['required', 'string', 'min:10', 'max:2000'],
        ]);

        try {
            Mail::to((string) (config('app.support_email') ?: config('mail.from.address')))->send(new ContactMessageMail($data));
        } catch (TransportExceptionInterface $exception) {
            Log::warning('Contact mail delivery failed.', ['exception_type' => $exception::class]);

            return response()->json([], 503);
        }

        return response()->json(['status' => 'ok']);
    }
}
