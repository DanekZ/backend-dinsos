<?php

namespace App\Services\Privacy;

use Illuminate\Support\Facades\DB;

class AccessReviewReport
{
    public function filterError(?string $since): ?string
    {
        if ($since === null) {
            return 'Isi --since=YYYY-MM-DD.';
        }

        if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $since, $match)
            || ! checkdate((int) $match[2], (int) $match[3], (int) $match[1])) {
            return 'Format --since harus YYYY-MM-DD.';
        }

        return null;
    }

    public function report(string $since): array
    {
        return [
            'since' => $since,
            'contains_pii' => false,
            'counts' => [
                'active_staff_by_role' => $this->activeStaffByRole(),
                'inactive_staff' => $this->inactiveStaffCount(),
                'audit_events_by_action' => $this->auditEventsByAction($since),
            ],
        ];
    }

    private function activeStaffByRole(): array
    {
        return DB::table('users')
            ->select('role', DB::raw('count(*) as total'))
            ->where('aktif', true)
            ->whereIn('role', ['admin', 'operator', 'viewer'])
            ->groupBy('role')
            ->pluck('total', 'role')
            ->map(fn ($total) => (int) $total)
            ->all();
    }

    private function inactiveStaffCount(): int
    {
        return DB::table('users')
            ->where('aktif', false)
            ->whereIn('role', ['admin', 'operator', 'viewer'])
            ->count();
    }

    private function auditEventsByAction(string $since): array
    {
        return DB::table('audit_logs')
            ->select('action', DB::raw('count(*) as total'))
            ->where('created_at', '>=', $since)
            ->groupBy('action')
            ->get()
            ->reduce(function (array $counts, object $row): array {
                $key = $this->safeActionKey((string) $row->action);
                $counts[$key] = ($counts[$key] ?? 0) + (int) $row->total;

                return $counts;
            }, []);
    }

    private function safeActionKey(string $action): string
    {
        return preg_match('/\b(?:\d[\s.-]?){16}\b/', $action) ? 'redacted_pii_action' : $action;
    }
}
