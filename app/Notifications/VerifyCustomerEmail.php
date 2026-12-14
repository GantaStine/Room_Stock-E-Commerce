<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;

class VerifyCustomerEmail extends Notification
{
    public function via(User $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $expiresInMinutes = (int) config('auth.verification.expire', 60);
        $verificationUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes($expiresInMinutes),
            [
                'id' => $notifiable->getKey(),
                'hash' => sha1($notifiable->getEmailForVerification()),
            ]
        );

        return (new MailMessage)
            ->subject('Verifikasi email Roomstock')
            ->greeting('Halo '.$notifiable->name)
            ->line('Verifikasi alamat email ini untuk mengaktifkan akun Roomstock Anda.')
            ->action('Verifikasi email', $verificationUrl)
            ->line("Tautan ini berlaku selama {$expiresInMinutes} menit.")
            ->line('Jika Anda tidak membuat akun Roomstock, abaikan email ini.');
    }
}
