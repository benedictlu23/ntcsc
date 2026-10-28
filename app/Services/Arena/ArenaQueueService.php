<?php

namespace App\Services\Arena;

use App\Models\Arena\ArenaQueueOverride;
use App\Models\Arena\DerbyArenaState;
use App\Models\Derby\Derby;
use App\Models\DerbySchedule\Schedule;
use App\Models\DerbySchedule\ScheduleDetail;
use App\Models\Scoring\DerbyResult;
use App\Services\Scoring\DerbyScoringService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class ArenaQueueService
{
    public function __construct(
        protected Derby $derbyModel,
        protected ScheduleDetail $scheduleDetailModel,
        protected DerbyArenaState $arenaStateModel,
        protected ArenaQueueOverride $overrideModel,
        protected DerbyScoringService $scoringService
    ) {
    }

    /**
     * Get or initialize the authoritative arena state for a derby.
     */
    public function getArenaState(int $derbyId): DerbyArenaState
    {
        $state = $this->arenaStateModel
            ->where('derby_id', $derbyId)
            ->with(['activeFight.match.matchLeft.entryDetail.entry', 'activeFight.match.matchRight.entryDetail.entry', 'pausedFight.match', 'activeJumpOff'])
            ->first();

        if ($state) {
            return $state;
        }

        return DB::transaction(function () use ($derbyId) {
            $derby = $this->derbyModel->findOrFail($derbyId);
            $schedule = Schedule::where('derby_id', $derbyId)
                ->whereNotIn('status', ['CANCELLED'])
                ->latest()
                ->first();

            $initialFightId = null;
            if ($schedule) {
                $firstUnconfirmed = $this->scheduleDetailModel
                    ->where('schedule_id', $schedule->id)
                    ->whereNotNull('match_id')
                    ->whereDoesntHave('match.result', function ($q) {
                        $q->where('status', 'CONFIRMED');
                    })
                    ->orderBy('fight_number')
                    ->first();

                $initialFightId = $firstUnconfirmed?->id;
            }

            return $this->arenaStateModel->firstOrCreate(
                ['derby_id' => $derbyId],
                [
                    'active_schedule_detail_id' => $initialFightId,
                    'paused_schedule_detail_id' => null,
                    'active_jump_off_id'        => null,
                    'operational_status'        => 'SEQUENTIAL_ACTIVE',
                    'pause_reason'              => null,
                ]
            );
        });
    }

    /**
     * Pause the current or specified fight with mandatory documented reason.
     */
    public function pauseFight(int $derbyId, int $scheduleDetailId, string $reason, ?int $userId = null): DerbyArenaState
    {
        $trimmedReason = trim($reason);
        if (empty($trimmedReason)) {
            throw new InvalidArgumentException('A documented reason is required to pause a fight.');
        }

        $arenaState = DB::transaction(function () use ($derbyId, $scheduleDetailId, $trimmedReason, $userId) {
            $this->assertDerbyNotClosed($derbyId);

            $fight = $this->scheduleDetailModel
                ->whereHas('schedule', fn ($q) => $q->where('derby_id', $derbyId))
                ->with(['match.result'])
                ->lockForUpdate()
                ->findOrFail($scheduleDetailId);

            if (! $fight->match_id) {
                throw new InvalidArgumentException('Cannot pause a fight slot without an assigned match.');
            }

            if ($fight->match?->result && $fight->match->result->isConfirmed()) {
                throw new InvalidArgumentException('Cannot pause a fight that already has an officially confirmed result.');
            }

            $state = $this->arenaStateModel->where('derby_id', $derbyId)->lockForUpdate()->first();
            if (! $state) {
                $state = $this->arenaStateModel->create([
                    'derby_id'                  => $derbyId,
                    'active_schedule_detail_id' => $scheduleDetailId,
                ]);
            }

            if ($state->isJumpOffActive()) {
                throw new InvalidArgumentException('Cannot pause while a Jump-Off fight is actively in progress. Complete or cancel the active jump-off first.');
            }

            $state->update([
                'active_schedule_detail_id' => $scheduleDetailId,
                'paused_schedule_detail_id' => $scheduleDetailId,
                'operational_status'        => 'PAUSED',
                'pause_reason'              => $trimmedReason,
                'updated_by'                => $userId,
            ]);

            return $state->fresh(['activeFight.match', 'pausedFight.match', 'activeJumpOff']);
        });

        $this->scoringService->broadcastUpdate($derbyId, 'FIGHT_PAUSED');

        return $arenaState;
    }

    /**
     * Get all eligible upcoming fights that can serve as a temporary jump-off.
     */
    public function getEligibleJumpOffFights(int $derbyId, ?int $pausedScheduleDetailId = null): Collection
    {
        $schedule = Schedule::where('derby_id', $derbyId)
            ->whereNotIn('status', ['CANCELLED'])
            ->latest()
            ->first();

        if (! $schedule) {
            return collect();
        }

        $pausedId = $pausedScheduleDetailId;
        if (! $pausedId) {
            $state = $this->arenaStateModel->where('derby_id', $derbyId)->first();
            $pausedId = $state?->paused_schedule_detail_id;
        }

        $fights = $this->scheduleDetailModel
            ->where('schedule_id', $schedule->id)
            ->whereNotNull('match_id')
            ->where('id', '!=', $pausedId ?? 0)
            ->whereDoesntHave('match.result', function ($q) {
                $q->where('status', 'CONFIRMED');
            })
            ->with([
                'match.matchLeft.entryDetail.entry',
                'match.matchRight.entryDetail.entry',
                'match.result',
            ])
            ->orderBy('fight_number')
            ->get();

        return $fights->map(function ($f) use ($pausedId) {
            $match = $f->match;
            $left = $match?->matchLeft?->entryDetail;
            $right = $match?->matchRight?->entryDetail;
            $res = $match?->result;

            $isEligible = ($match && $match->status === 'MATCHED' && (! $res || ! $res->isConfirmed()));

            return [
                'schedule_detail_id' => $f->id,
                'fight_number'       => $f->fight_number,
                'match_id'           => $f->match_id,
                'match_number'       => $match?->match_number,
                'category'           => $left?->category ?: ($right?->category ?: 'COCK'),
                'start_time'         => $f->start_time,
                'is_eligible'        => $isEligible,
                'left' => [
                    'entry_id'   => $left?->entry?->id,
                    'entry_name' => $left?->entry?->entry_name ?? 'Vacant Left',
                    'owner'      => $left?->entry?->owner ?? '-',
                    'weight'     => $left?->weight,
                    'wing_band'  => $left?->wing_band,
                ],
                'right' => [
                    'entry_id'   => $right?->entry?->id,
                    'entry_name' => $right?->entry?->entry_name ?? 'Vacant Right',
                    'owner'      => $right?->entry?->owner ?? '-',
                    'weight'     => $right?->weight,
                    'wing_band'  => $right?->wing_band,
                ],
                'current_result_status' => $res?->status ?? 'UNRECORDED',
            ];
        });
    }

    /**
     * Activate a jump-off fight to take temporary priority in the arena.
     */
    public function activateJumpOff(
        int $derbyId,
        int $jumpOffScheduleDetailId,
        ?string $reason = null,
        ?int $userId = null
    ): DerbyArenaState {
        $arenaState = DB::transaction(function () use ($derbyId, $jumpOffScheduleDetailId, $reason, $userId) {
            $this->assertDerbyNotClosed($derbyId);

            $state = $this->arenaStateModel->where('derby_id', $derbyId)->lockForUpdate()->first();
            if (! $state || ! $state->paused_schedule_detail_id) {
                throw new InvalidArgumentException('Cannot activate Jump-Off: There is no paused fight waiting in the arena.');
            }

            if ($state->isJumpOffActive()) {
                throw new InvalidArgumentException('A Jump-Off fight is already active. Complete or cancel it before activating another.');
            }

            if ($state->paused_schedule_detail_id === $jumpOffScheduleDetailId) {
                throw new InvalidArgumentException('Cannot select the paused fight as its own jump-off replacement.');
            }

            $jumpOffFight = $this->scheduleDetailModel
                ->whereHas('schedule', fn ($q) => $q->where('derby_id', $derbyId))
                ->with(['match.result'])
                ->lockForUpdate()
                ->findOrFail($jumpOffScheduleDetailId);

            if (! $jumpOffFight->match_id || $jumpOffFight->match?->status !== 'MATCHED') {
                throw new InvalidArgumentException('Selected jump-off fight is not fully paired or matched.');
            }

            if ($jumpOffFight->match?->result && $jumpOffFight->match->result->isConfirmed()) {
                throw new InvalidArgumentException('Cannot select a fight that has already been confirmed.');
            }

            $override = $this->overrideModel->create([
                'derby_id'                    => $derbyId,
                'schedule_id'                 => $jumpOffFight->schedule_id,
                'paused_schedule_detail_id'   => $state->paused_schedule_detail_id,
                'jump_off_schedule_detail_id' => $jumpOffScheduleDetailId,
                'status'                      => 'ACTIVE',
                'pause_reason'                => $state->pause_reason,
                'jump_off_reason'             => $reason ? trim($reason) : 'Temporary arena jump-off priority',
                'created_by'                  => $userId,
                'activated_at'                => now(),
            ]);

            $state->update([
                'active_schedule_detail_id' => $jumpOffScheduleDetailId,
                'active_jump_off_id'        => $override->id,
                'operational_status'        => 'JUMP_OFF_ACTIVE',
                'updated_by'                => $userId,
            ]);

            return $state->fresh(['activeFight.match', 'pausedFight.match', 'activeJumpOff']);
        });

        $this->scoringService->broadcastUpdate($derbyId, 'JUMP_OFF_ACTIVATED');

        return $arenaState;
    }

    /**
     * Cancel an unstarted jump-off operation and restore the original paused fight.
     */
    public function cancelJumpOff(int $derbyId, string $reason, ?int $userId = null): DerbyArenaState
    {
        $trimmedReason = trim($reason);
        if (empty($trimmedReason)) {
            throw new InvalidArgumentException('A documented reason is required to cancel a Jump-Off.');
        }

        $arenaState = DB::transaction(function () use ($derbyId, $trimmedReason, $userId) {
            $this->assertDerbyNotClosed($derbyId);

            $state = $this->arenaStateModel->where('derby_id', $derbyId)->lockForUpdate()->first();
            if (! $state || ! $state->active_jump_off_id || ! $state->isJumpOffActive()) {
                throw new InvalidArgumentException('Cannot cancel Jump-Off: No active Jump-Off is in progress.');
            }

            $override = $this->overrideModel->lockForUpdate()->findOrFail($state->active_jump_off_id);

            // Guard: If the jump-off fight was already confirmed, do not allow cancellation
            $jumpOffFight = $this->scheduleDetailModel->with(['match.result'])->find($override->jump_off_schedule_detail_id);
            if ($jumpOffFight?->match?->result && $jumpOffFight->match->result->isConfirmed()) {
                throw new InvalidArgumentException('Cannot cancel Jump-Off: This fight has already been officially confirmed and scored.');
            }

            $override->update([
                'status'              => 'CANCELLED',
                'cancelled_at'        => now(),
                'cancelled_by'        => $userId,
                'cancellation_reason' => $trimmedReason,
            ]);

            $state->update([
                'active_schedule_detail_id' => $state->paused_schedule_detail_id,
                'active_jump_off_id'        => null,
                'operational_status'        => 'PAUSED',
                'updated_by'                => $userId,
            ]);

            return $state->fresh(['activeFight.match', 'pausedFight.match', 'activeJumpOff']);
        });

        $this->scoringService->broadcastUpdate($derbyId, 'JUMP_OFF_CANCELLED');

        return $arenaState;
    }

    /**
     * Automatically called when any match result is confirmed.
     * If the confirmed match was an active jump-off, finalizes the override and restores the paused fight.
     */
    public function handleResultConfirmed(DerbyResult $result, ?int $userId = null): void
    {
        $derbyId = (int) $result->derby_id;
        $matchId = (int) $result->match_id;

        $activeOverride = $this->overrideModel
            ->where('derby_id', $derbyId)
            ->where('status', 'ACTIVE')
            ->whereHas('jumpOffFight', function ($q) use ($matchId) {
                $q->where('match_id', $matchId);
            })
            ->lockForUpdate()
            ->first();

        if ($activeOverride) {
            $activeOverride->update([
                'status'       => 'COMPLETED',
                'completed_at' => now(),
            ]);

            $state = $this->arenaStateModel->where('derby_id', $derbyId)->lockForUpdate()->first();
            if ($state) {
                $pausedFightId = $state->paused_schedule_detail_id;

                // Continuous Bypass Pipeline: Look for the next uncompleted fight in schedule, excluding paused fight
                $nextUnconfirmed = $this->scheduleDetailModel
                    ->whereHas('schedule', fn ($q) => $q->where('derby_id', $derbyId))
                    ->whereNotNull('match_id')
                    ->when($pausedFightId, fn ($q) => $q->where('id', '!=', $pausedFightId))
                    ->whereDoesntHave('match.result', function ($q) {
                        $q->where('status', 'CONFIRMED');
                    })
                    ->orderBy('fight_number')
                    ->first();

                if ($nextUnconfirmed && $pausedFightId) {
                    $newOverride = $this->overrideModel->create([
                        'derby_id'                    => $derbyId,
                        'schedule_id'                 => $nextUnconfirmed->schedule_id,
                        'paused_schedule_detail_id'   => $pausedFightId,
                        'jump_off_schedule_detail_id' => $nextUnconfirmed->id,
                        'status'                      => 'ACTIVE',
                        'pause_reason'                => $state->pause_reason,
                        'jump_off_reason'             => 'Continuous queue progression while Fight #' . ($state->pausedFight?->fight_number ?? $pausedFightId) . ' is on hold',
                        'created_by'                  => $userId,
                        'activated_at'                => now(),
                    ]);

                    $state->update([
                        'active_schedule_detail_id' => $nextUnconfirmed->id,
                        'active_jump_off_id'        => $newOverride->id,
                        'operational_status'        => 'JUMP_OFF_ACTIVE',
                        'updated_by'                => $userId,
                    ]);

                    $this->scoringService->broadcastUpdate($derbyId, 'QUEUE_ADVANCED', $result->id);

                    return;
                }

                // If no other uncompleted fights remain, restore the paused fight to READY_TO_RESUME
                $state->update([
                    'active_schedule_detail_id' => $pausedFightId,
                    'active_jump_off_id'        => null,
                    'operational_status'        => 'READY_TO_RESUME',
                    'updated_by'                => $userId,
                ]);
            }

            $this->scoringService->broadcastUpdate($derbyId, 'JUMP_OFF_RESTORED', $result->id);

            return;
        }

        // If it was the regular active fight, advance to the next sequential unconfirmed fight
        $state = $this->arenaStateModel->where('derby_id', $derbyId)->lockForUpdate()->first();
        if ($state && $state->isSequentialActive()) {
            $activeDetail = $state->activeFight;
            if ($activeDetail && (int) $activeDetail->match_id === (int) $matchId) {
                $nextFight = $this->scheduleDetailModel
                    ->whereHas('schedule', fn ($q) => $q->where('derby_id', $derbyId))
                    ->whereNotNull('match_id')
                    ->where('id', '!=', $activeDetail->id)
                    ->whereDoesntHave('match.result', function ($q) {
                        $q->where('status', 'CONFIRMED');
                    })
                    ->orderBy('fight_number')
                    ->first();

                $state->update([
                    'active_schedule_detail_id' => $nextFight?->id,
                    'updated_by'                => $userId,
                ]);

                $this->scoringService->broadcastUpdate($derbyId, 'QUEUE_ADVANCED', $result->id);
            }
        }
    }

    /**
     * Explicitly resume the physical fight in the pit after pause or jump-off restoration.
     */
    public function resumeFight(int $derbyId, ?int $userId = null): DerbyArenaState
    {
        $arenaState = DB::transaction(function () use ($derbyId, $userId) {
            $this->assertDerbyNotClosed($derbyId);

            $state = $this->arenaStateModel->where('derby_id', $derbyId)->lockForUpdate()->first();
            if (! $state) {
                throw new InvalidArgumentException('No arena state found for this derby.');
            }

            if ($state->isJumpOffActive()) {
                if ($state->active_jump_off_id) {
                    $activeOverride = $this->overrideModel->lockForUpdate()->find($state->active_jump_off_id);
                    if ($activeOverride) {
                        $jumpFight = $this->scheduleDetailModel->with(['match.result'])->find($activeOverride->jump_off_schedule_detail_id);
                        if ($jumpFight?->match?->result && $jumpFight->match->result->isConfirmed()) {
                            throw new InvalidArgumentException('Cannot resume paused fight while a confirmed Jump-Off bout is finalizing.');
                        }

                        $activeOverride->update([
                            'status'              => 'CANCELLED',
                            'cancelled_at'        => now(),
                            'cancelled_by'        => $userId,
                            'cancellation_reason' => 'Cancelled to resume held fight #' . ($state->pausedFight?->fight_number ?? $state->paused_schedule_detail_id),
                        ]);
                    }
                }
            } elseif (! in_array($state->operational_status, ['PAUSED', 'READY_TO_RESUME'], true)) {
                return $state; // Already active
            }

            $resumedFightId = $state->paused_schedule_detail_id ?: $state->active_schedule_detail_id;

            $state->update([
                'active_schedule_detail_id' => $resumedFightId,
                'paused_schedule_detail_id' => null,
                'active_jump_off_id'        => null,
                'pause_reason'              => null,
                'operational_status'        => 'SEQUENTIAL_ACTIVE',
                'updated_by'                => $userId,
            ]);

            return $state->fresh(['activeFight.match', 'pausedFight.match', 'activeJumpOff']);
        });

        $this->scoringService->broadcastUpdate($derbyId, 'FIGHT_RESUMED');

        return $arenaState;
    }

    /**
     * Assert that the derby is not closed or locked.
     */
    protected function assertDerbyNotClosed(int $derbyId): void
    {
        $derby = $this->derbyModel->with(['scoringRule'])->findOrFail($derbyId);
        if ($derby->status === 'CLOSED' || ($derby->scoringRule && $derby->scoringRule->is_locked)) {
            throw new InvalidArgumentException('This derby has been finalized and locked. Arena queue modifications are not permitted.');
        }
    }
}
