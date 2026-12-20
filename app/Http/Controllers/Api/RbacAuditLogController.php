<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\RbacAuditLogResource;
use App\Models\RbacAuditLog;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class RbacAuditLogController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Role::class);

        $query = RbacAuditLog::query()->with(['actor:id,name,username', 'subject']);

        $action = trim((string) $request->input('action', ''));
        if ($action !== '') {
            $query->where('action', $action);
        }

        $this->applyCategory($query, (string) $request->input('category', ''));

        $search = trim((string) $request->input('search', ''));
        if ($search !== '') {
            $query->where(function (Builder $inner) use ($search): void {
                $inner->where('action', 'like', '%' . $search . '%')
                    ->orWhere('meta', 'like', '%' . $search . '%')
                    ->orWhereHas('actor', function (Builder $actor) use ($search): void {
                        $actor->where('name', 'like', '%' . $search . '%')
                            ->orWhere('username', 'like', '%' . $search . '%');
                    })
                    ->orWhereHasMorph('subject', [User::class], function (Builder $subject) use ($search): void {
                        $subject->where('name', 'like', '%' . $search . '%')
                            ->orWhere('username', 'like', '%' . $search . '%');
                    })
                    ->orWhereHasMorph('subject', [Role::class], function (Builder $subject) use ($search): void {
                        $subject->where('name', 'like', '%' . $search . '%')
                            ->orWhere('label', 'like', '%' . $search . '%');
                    });
            });
        }

        $logs = $query
            ->latest('id')
            ->paginate(max(1, min((int) $request->input('per_page', 25), 100)));

        return RbacAuditLogResource::collection($logs)->additional([
            'summary' => [
                'total' => RbacAuditLog::query()->count(),
                'today' => RbacAuditLog::query()->whereDate('created_at', today())->count(),
                'role_changes' => RbacAuditLog::query()->where('action', 'like', 'role.%')->count(),
                'access_changes' => RbacAuditLog::query()
                    ->where(function (Builder $inner): void {
                        $inner->where('action', 'like', 'user.%')
                            ->orWhere('action', 'roles.assigned');
                    })
                    ->count(),
            ],
            'actions' => RbacAuditLog::query()
                ->select('action')
                ->distinct()
                ->orderBy('action')
                ->pluck('action')
                ->values()
                ->all(),
        ]);
    }

    private function applyCategory(Builder $query, string $category): void
    {
        if ($category === 'roles') {
            $query->where('action', 'like', 'role.%');

            return;
        }

        if ($category === 'users') {
            $query->where(function (Builder $inner): void {
                $inner->where('action', 'like', 'user.%')
                    ->orWhere('action', 'roles.assigned');
            });

            return;
        }

        if ($category === 'system') {
            $query->where('action', 'like', 'system.%');
        }
    }
}
