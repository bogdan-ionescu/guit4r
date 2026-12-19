<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class RecruitmentMetrics
{
    /**
     * Count active members who redeemed an invitation sent by each member.
     * Pending, unredeemed, and deleted accounts are not recruits.
     *
     * @param  Collection<int, User>  $members
     * @return array<int, int>
     */
    public function countsFor(Collection $members): array
    {
        $ids = $members->map(fn (User $member) => $member->id)->all();
        $counts = array_fill_keys($ids, 0);

        if ($ids === []) {
            return $counts;
        }

        $recruits = DB::table('invitations as invitation')
            ->join('users as recruit', 'recruit.id', '=', 'invitation.redeemed_by_id')
            ->whereIn('invitation.sender_id', $ids)
            ->whereNotNull('invitation.redeemed_at')
            ->whereNotNull('recruit.username')
            ->where('recruit.membership_pending', false)
            ->whereNull('recruit.deleted_at')
            ->selectRaw('invitation.sender_id, COUNT(DISTINCT invitation.redeemed_by_id) as recruit_count')
            ->groupBy('invitation.sender_id')
            ->pluck('recruit_count', 'sender_id');

        foreach ($recruits as $senderId => $count) {
            $counts[$senderId] = (int) $count;
        }

        return $counts;
    }
}
