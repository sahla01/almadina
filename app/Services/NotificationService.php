<?php

namespace App\Services;

use App\Models\CatalogDispatch;
use App\Models\Customer;
use App\Models\CustomerCatalogDamage;
use App\Models\CustomerCatalogReturn;
use App\Models\Notification;
use App\Models\SalesmanCatalogReturn;
use App\Models\User;
use App\Models\Visit;

class NotificationService
{
    public function send(
        User $user,
        string $title,
        string $message,
        string $type,
        $referenceType = null,
        $referenceId = null,
        array $extraData = []
    ) {
        // dd('NotificationService Called');

        /*
        |--------------------------------------------------------------------------
        | Save Notification History
        |--------------------------------------------------------------------------
        */

        $notification = Notification::create([

            'user_id' => $user->id,

            'salesman_id' => optional($user->salesman)->id,

            'title' => $title,

            'message' => $message,

            'type' => $type,

            'reference_type' => $referenceType,

            'reference_id' => $referenceId,

            'extra_data' => $extraData,

        ]);

        /*
        |--------------------------------------------------------------------------
        | Firebase Push
        |--------------------------------------------------------------------------
        */

        if (! empty($user->fcm_token)) {
            // dd('Before Firebase');

            app(FirebaseNotificationService::class)
                ->sendNotification(

                    $user->fcm_token,

                    $title,

                    $message,

                    [

                        'notification_id' => (string) $notification->id,

                        'type' => $type,

                        'reference_id' => (string) $referenceId,

                        'reference_type' => (string) $referenceType,

                    ]

                );

        }

        return $notification;
    }

    public function index($request)
    {
        $user = auth('api')->user();

        $notifications = Notification::where('user_id', $user->id)
            ->latest()
            ->orderByDesc('id')
            ->paginate($request->per_page ?? 20);

        $notifications->getCollection()->transform(fn (Notification $notification) => $this->transformNotification($notification));

        return [

            'status' => true,

            'message' => 'Notification list.',

            'result' => $notifications,

        ];
    }

    public function show($id)
    {
        $user = auth('api')->user();

        $notification = Notification::where('user_id', $user->id)
            ->findOrFail($id);

        $notification = $this->transformNotification($notification);

        return [

            'status' => true,

            'message' => 'Notification details.',

            'result' => $notification,

        ];
    }

    public function read($id)
    {
        $user = auth('api')->user();

        $notification = Notification::where('user_id', $user->id)
            ->findOrFail($id);

        $notification->update([
            'is_read' => true,
            'read_at' => now(),
        ]);

        return [
            'status' => true,
            'message' => 'Notification marked as read.',
        ];
    }

    public function readAll()
    {
        $user = auth('api')->user();

        Notification::where('user_id', $user->id)
            ->where('is_read', false)
            ->update([
                'is_read' => true,
                'read_at' => now(),
            ]);

        return [
            'status' => true,
            'message' => 'All notifications marked as read.',
        ];
    }

    public function unreadCount()
    {
        $user = auth('api')->user();

        return [
            'status' => true,
            'result' => [
                'count' => Notification::where('user_id', $user->id)
                    ->where('is_read', false)
                    ->count(),
            ],
        ];
    }

    public function transformNotification(Notification $notification): Notification
    {
        $notification->reference_type = match ($notification->reference_type) {
            Customer::class => 'customer',
            Visit::class => 'visit',
            CatalogDispatch::class => 'dispatch',
            SalesmanCatalogReturn::class => 'salesman_catalog_return',
            CustomerCatalogReturn::class => 'customer_catalog_return',
            CustomerCatalogDamage::class => match ($notification->type) {
                'salesman_catalog_loss', 'customer_catalog_lost' => 'salesman_catalog_loss',
                default => 'salesman_catalog_damage',
            },
            default => $notification->reference_type,
        };

        $notification->activity_type = match ($notification->type) {
            'salesman_catalog_return', 'customer_catalog_return' => $notification->type,
            'salesman_catalog_damage', 'salesman_catalog_loss' => $notification->type,
            'customer_catalog_damaged', 'customer_catalog_lost' => $notification->type,
            'visit', 'visit_completed' => 'visit',
            'dispatch', 'catalog_dispatch' => 'dispatch',
            'customer_created', 'customer_added' => 'customer',
            default => $notification->reference_type,
        };

        return $notification;
    }

    public function notifyDirectors(
        string $title,
        string $message,
        string $type,
        $referenceType = null,
        $referenceId = null,
        array $extraData = []
    ) {
        $recipients = User::all()->filter(function ($user) {
            return $user->isDirector() || $user->isSuperAdmin() || $user->isAdmin();
        });

        foreach ($recipients as $recipient) {
            $this->send(
                $recipient,
                $title,
                $message,
                $type,
                $referenceType,
                $referenceId,
                $extraData
            );
        }
    }
}
