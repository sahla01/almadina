<?php

namespace App\Http\Controllers;

use App\Http\Requests\ActivityLog\PurgeActivityLogsRequest;
use App\Models\User;
use App\Services\ActivityLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ActivityLogController extends Controller
{
    public function __construct(
        private ActivityLogService $activityLogService,
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();

        return view('activity-logs.index', [
            'branches' => $this->activityLogService->branchOptions(),
            'users' => $this->activityLogService->userOptions(),
            'filterOptions' => $this->activityLogService->filterOptions(),
            'canDelete' => $user?->hasPermission('activity_logs.delete') ?? false,
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $filters = $this->filtersFromRequest($request);

        $paginator = $this->activityLogService->paginate($filters);
        $payload = $paginator->toArray();
        $payload['stats'] = $this->activityLogService->stats($filters);
        $payload['filter_options'] = $this->activityLogService->filterOptions();

        return response()->json($payload);
    }

    public function show(int $activityLog): JsonResponse
    {
        return response()->json([
            'data' => $this->activityLogService->detail($activityLog),
        ]);
    }

    /**
     * Permanently remove a single activity log from the database.
     */
    public function destroy(int $activityLog): JsonResponse
    {
        $this->activityLogService->permanentlyDelete($activityLog);

        return response()->json([
            'message' => 'Activity log permanently removed.',
        ]);
    }

    /**
     * Permanently purge activity logs (selected, older than, filtered, or all).
     */
    public function purge(PurgeActivityLogsRequest $request): JsonResponse
    {
        $result = $this->activityLogService->permanentlyPurge($request->validated());

        return response()->json([
            'message' => $result['deleted'] === 1
                ? '1 activity log permanently removed.'
                : "{$result['deleted']} activity logs permanently removed.",
            'deleted' => $result['deleted'],
            'mode' => $result['mode'],
        ]);
    }

    /**
     * Mobile / API feed for the authenticated user.
     */
    public function apiIndex(Request $request): JsonResponse
    {
        $user = $request->user();
        $filters = $this->filtersFromRequest($request);
        $paginator = $this->activityLogService->paginateForApi(
            $filters,
            (int) $user->id,
            $this->canViewAllActivityLogs($user),
        );

        return response()->json([
            'status' => true,
            'message' => 'Activity logs loaded successfully.',
            'result' => $paginator->toArray(),
        ]);
    }

    public function apiShow(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $canViewAll = $this->canViewAllActivityLogs($user);
        $detail = $this->activityLogService->detail($id, applyBranchScope: $canViewAll);

        if (! $canViewAll && (int) ($detail['user']['id'] ?? 0) !== (int) $user->id) {
            abort(403, 'You can only view your own activity logs.');
        }

        return response()->json([
            'status' => true,
            'message' => 'Activity log loaded successfully.',
            'result' => $detail,
        ]);
    }

    private function canViewAllActivityLogs(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        if ($user->isSuperAdmin()) {
            return true;
        }

        return $user->hasPermission('activity_logs.view') && $user->role !== 'SalesMen';
    }

    /**
     * @return array<string, mixed>
     */
    private function filtersFromRequest(Request $request): array
    {
        return [
            'search' => $request->string('search')->toString(),
            'user_id' => $request->integer('user_id') ?: null,
            'log_name' => $request->string('log_name')->toString() ?: null,
            'event' => $request->string('event')->toString() ?: null,
            'source' => $request->string('source')->toString() ?: null,
            'status' => $request->string('status')->toString() ?: null,
            'branch_id' => $request->integer('branch_id') ?: null,
            'country_id' => $request->integer('country_id') ?: null,
            'date_from' => $request->string('date_from')->toString() ?: null,
            'date_to' => $request->string('date_to')->toString() ?: null,
            'device_type' => $request->string('device_type')->toString() ?: null,
            'platform' => $request->string('platform')->toString() ?: null,
            'only_failed' => $request->boolean('only_failed'),
            'sort_by' => $request->string('sort_by', 'created_at')->toString(),
            'sort_dir' => $request->string('sort_dir', 'desc')->toString(),
            'page' => $request->integer('page', 1),
            'per_page' => $request->integer('per_page', 15),
        ];
    }
}
