<?php

namespace App\Http\Controllers;

use App\Models\Notification;
use App\Services\NotificationService;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function __construct(
        private NotificationService $notificationService
    ) {}

    public function index(Request $request)
    {
        return response()->json(
            $this->notificationService->index($request)
        );
    }

    public function show($id)
    {
        return response()->json(
            $this->notificationService->show($id)
        );
    }

    public function read($id)
    {
        return response()->json(
            $this->notificationService->read($id)
        );
    }

    public function readAll()
    {
        return response()->json(
            $this->notificationService->readAll()
        );
    }

    public function unreadCount()
    {
        return response()->json(
            $this->notificationService->unreadCount()
        );
    }

    /**
     * Web (session-auth) notification list – returns JSON for the topbar dropdown.
     */
    public function webIndex(Request $request)
    {
        $user = auth()->user();

        $notifications = Notification::where('user_id', $user->id)
            ->latest()
            ->orderByDesc('id')
            ->limit(20)
            ->get()
            ->map(function (Notification $notification) {
                return [
                    'id' => $notification->id,
                    'title' => $notification->title,
                    'message' => $notification->message,
                    'type' => $notification->type,
                    'activity_type' => $notification->activity_type,
                    'reference_type' => $this->notificationService->transformNotification($notification)->reference_type,
                    'is_read' => (bool) $notification->is_read,
                    'created_at' => $notification->created_at?->diffForHumans(),
                ];
            });

        $unread = Notification::where('user_id', $user->id)
            ->where('is_read', false)
            ->count();

        return response()->json([
            'notifications' => $notifications,
            'unread_count' => $unread,
        ]);
    }

    /**
     * Mark a single notification as read (web session auth).
     */
    public function webRead(int $id)
    {
        $user = auth()->user();

        Notification::where('user_id', $user->id)
            ->findOrFail($id)
            ->update(['is_read' => true, 'read_at' => now()]);

        return response()->json(['ok' => true]);
    }

    /**
     * Mark all notifications as read (web session auth).
     */
    public function webReadAll()
    {
        $user = auth()->user();

        Notification::where('user_id', $user->id)
            ->where('is_read', false)
            ->update(['is_read' => true, 'read_at' => now()]);

        return response()->json(['ok' => true]);
    }
}
