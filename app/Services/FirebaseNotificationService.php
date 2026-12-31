<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;
use Kreait\Firebase\Factory;
use Kreait\Firebase\Messaging\CloudMessage;
use Kreait\Firebase\Messaging\Notification;

class FirebaseNotificationService
{
    public function sendNotification(
        string $deviceToken,
        string $title,
        string $body,
        array $data = []
    ): void {

        try {

            // Check JSON file exists
            if (! file_exists(storage_path('app/firebase/firebase-credentials.json'))) {
                throw new \Exception(
                    'Firebase JSON file not found : '.
                    storage_path('app/firebase/firebase-credentials.json')
                );
            }

            // Create Firebase Factory
            $factory = (new Factory)
                ->withServiceAccount(
                    storage_path('app/firebase/firebase-credentials.json')
                );

            // Create Messaging
            $messaging = $factory->createMessaging();

            // Create Notification
            $message = CloudMessage::withTarget('token', $deviceToken)
                ->withNotification(
                    Notification::create($title, $body)
                )
                ->withData($data);

            // Send Notification
            $result = $messaging->send($message);
            Log::info('Notification sent');

            // dd([
            //     'status' => 'SUCCESS',
            //     'firebase_response' => $result,
            // ]);

        } catch (\Throwable $e) {
            Log::error($e->getMessage());

            // dd([
            //     'status' => 'FAILED',
            //     'class' => get_class($e),
            //     'message' => $e->getMessage(),
            //     'file' => $e->getFile(),
            //     'line' => $e->getLine(),
            //     'trace' => $e->getTraceAsString(),
            // ]);
        }
    }
}
