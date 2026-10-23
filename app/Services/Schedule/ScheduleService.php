<?php

namespace App\Services\Schedule;

use Illuminate\Support\Facades\DB;
use App\Models\DerbyMatchUp\MatchUp;
use App\Models\DerbyMatchUp\MatchDetail;
use App\Models\Derby\Derby;
use App\Models\DerbySchedule\Schedule;
use App\Models\DerbySchedule\ScheduleDetail;
use App\Models\DerbyEntry\Entry;
use Carbon\Carbon;

class ScheduleService
{
    protected $match;
    protected $matchDetail;
    protected $derbyModel;
    protected $scheduleModel;
    protected $schedDetail;


    public function __construct(MatchUp $match, MatchDetail $matchDetail, Derby $derbyModel, Schedule $scheduleModel, ScheduleDetail $schedDetail)
    {
        $this->match = $match;
        $this->matchDetail = $matchDetail;
        $this->derbyModel = $derbyModel;
        $this->scheduleModel = $scheduleModel;
        $this->schedDetail = $schedDetail;
    }

    public function createSchedule(array $data): Schedule
    {
        return DB::transaction(function () use ($data) {
            $currentYear = now()->year;
            $yearlyCount = $this->scheduleModel
                ->whereYear('created_at', $currentYear)
                ->count() + 1;

            $reference = 'SCH-' . now()->format('my') . '-' . str_pad((string) $yearlyCount, 2, '0', STR_PAD_LEFT);

            $payload = [
                'reference' => $reference,
                'derby_id' => $data['derby_id'],
                'schedule_date' => $data['schedule_date'],
                'schedule_time' => $data['schedule_time'],
                'game_per_hour' => $data['game_per_hour'],
                'min_interval' => $data['min_interval'],
                'remarks' => $data['remarks'],
                'status' =>  'OPEN',
            ];

            $secondsPerMatch = (int) round((3600 / $data['game_per_hour']));
            $currentTime = Carbon::parse($data['schedule_time']);
            $matchCount = MatchUp::where('derby_id', $data['derby_id'])->get()->count();
            $fightNumber = 1;
            $scheduledMatches = [];

            while ($matchCount > 0) {
                $scheduledMatches[] = [
                    'fight_number' => $fightNumber,
                    'start_date' => $data['schedule_date'],
                    'start_time' => $currentTime->copy(),
                ];

                $currentTime->addSeconds($secondsPerMatch);
                $fightNumber++;
                $matchCount--;
            }
            $sched = $this->scheduleModel->create($payload);
            $sched->scheduleDetails()->createMany($scheduledMatches);
            return $sched;
        });
    }

    public function addToSchedule(array $data): ScheduleDetail
    {
        return DB::transaction(function () use ($data) {
            // 1. Find the specific record first
            $schedDetail = $this->schedDetail
                ->where('schedule_id', $data['schedule_id'])
                ->where('fight_number', $data['fight_number'])
                ->first();

            if (!$schedDetail) {
                throw new \Exception("Fight #{$data['fight_number']} slot not found in schedule.");
            }

            // Remove this match if it was already placed in another slot of this schedule
            $this->schedDetail
                ->where('schedule_id', $data['schedule_id'])
                ->where('match_id', $data['match_id'])
                ->where('fight_number', '!=', $data['fight_number'])
                ->update([
                    'match_id'  => null,
                    'highlight' => null,
                ]);

            // 2. Update the model
            $schedDetail->update([
                'match_id' => $data['match_id'],
            ]);

            // 3. Recalculate interval violations across all scheduled fights
            $this->recalculateIntervalViolations((int) $data['schedule_id']);

            return $schedDetail->fresh();
        });
    }

    public function setColor(array $data): ScheduleDetail
    {
        return DB::transaction(function () use ($data) {
            // 1. Find the specific record first
            $schedDetail = $this->schedDetail
                ->where('schedule_id', $data['schedule_id'])
                ->where('fight_number', $data['fight_number'])
                ->first();

            // Optional: Handle case where record doesn't exist
            if (!$schedDetail) {
                throw new \Exception("Schedule detail not found.");
            }

            // 2. Update the model
            $schedDetail->update([
                'highlight' => $data['color'],
            ]);
            // 3. Return the model instance to satisfy the return type
            return $schedDetail;
        });
    }

    public function swapFights(int $scheduleId, int $fightNumberA, int $fightNumberB): void
    {
        if ($fightNumberA === $fightNumberB) {
            throw new \Exception("Cannot swap a fight with itself.");
        }

        DB::transaction(function () use ($scheduleId, $fightNumberA, $fightNumberB) {
            $slotA = $this->schedDetail
                ->where('schedule_id', $scheduleId)
                ->where('fight_number', $fightNumberA)
                ->lockForUpdate()
                ->first();

            $slotB = $this->schedDetail
                ->where('schedule_id', $scheduleId)
                ->where('fight_number', $fightNumberB)
                ->lockForUpdate()
                ->first();

            if (!$slotA || !$slotB) {
                throw new \Exception("One or both fight schedule entries were not found.");
            }

            $tempMatchId = $slotA->match_id;
            $tempHighlight = $slotA->highlight;

            $slotA->update([
                'match_id'  => $slotB->match_id,
                'highlight' => $slotB->highlight,
            ]);

            $slotB->update([
                'match_id'  => $tempMatchId,
                'highlight' => $tempHighlight,
            ]);

            // Recalculate interval violations across all scheduled fights
            $this->recalculateIntervalViolations($scheduleId);
        });
    }

    public function moveFight(int $scheduleId, int $sourceFightNumber, int $targetFightNumber, string $mode = 'shift'): void
    {
        if ($sourceFightNumber === $targetFightNumber) {
            throw new \Exception("Cannot move a fight to its current position.");
        }

        DB::transaction(function () use ($scheduleId, $sourceFightNumber, $targetFightNumber, $mode) {
            $minFight = min($sourceFightNumber, $targetFightNumber);
            $maxFight = max($sourceFightNumber, $targetFightNumber);

            $slots = $this->schedDetail
                ->where('schedule_id', $scheduleId)
                ->whereBetween('fight_number', [$minFight, $maxFight])
                ->lockForUpdate()
                ->orderBy('fight_number', 'asc')
                ->get()
                ->keyBy('fight_number');

            if (! isset($slots[$sourceFightNumber]) || ! isset($slots[$targetFightNumber])) {
                throw new \Exception("One or both fight schedule entries were not found.");
            }

            $sourceSlot = $slots[$sourceFightNumber];
            $targetSlot = $slots[$targetFightNumber];

            if ($mode === 'direct' && is_null($targetSlot->match_id)) {
                $targetSlot->update([
                    'match_id'  => $sourceSlot->match_id,
                    'highlight' => $sourceSlot->highlight,
                ]);

                $sourceSlot->update([
                    'match_id'  => null,
                    'highlight' => null,
                ]);
            } else {
                $snapshot = [];
                foreach ($slots as $fNum => $slot) {
                    $snapshot[$fNum] = [
                        'match_id'  => $slot->match_id,
                        'highlight' => $slot->highlight,
                    ];
                }

                $newState = [];
                if ($sourceFightNumber < $targetFightNumber) {
                    for ($i = $sourceFightNumber; $i < $targetFightNumber; $i++) {
                        $newState[$i] = $snapshot[$i + 1];
                    }
                    $newState[$targetFightNumber] = $snapshot[$sourceFightNumber];
                } else {
                    $newState[$targetFightNumber] = $snapshot[$sourceFightNumber];
                    for ($i = $targetFightNumber + 1; $i <= $sourceFightNumber; $i++) {
                        $newState[$i] = $snapshot[$i - 1];
                    }
                }

                foreach ($slots as $fNum => $slot) {
                    if (isset($newState[$fNum])) {
                        $slot->update([
                            'match_id'  => $newState[$fNum]['match_id'],
                            'highlight' => $newState[$fNum]['highlight'],
                        ]);
                    }
                }
            }

            // Recalculate interval violations across all scheduled fights
            $this->recalculateIntervalViolations($scheduleId);
        });
    }

    public function recalculateIntervalViolations(int $scheduleId): void
    {
        $schedule = $this->scheduleModel->findOrFail($scheduleId);
        $minInterval = max(1, (int) $schedule->min_interval);

        $details = $this->schedDetail
            ->where('schedule_id', $scheduleId)
            ->with([
                'match.matchLeft.entryDetail',
                'match.matchRight.entryDetail',
            ])
            ->orderBy('fight_number', 'asc')
            ->get();

        $lastFightPerEntry = [];

        foreach ($details as $detail) {
            if (! $detail->match_id || ! $detail->match) {
                if ($detail->highlight !== null) {
                    $detail->update(['highlight' => null]);
                }
                continue;
            }

            $leftEntryId = $detail->match->matchLeft?->entryDetail?->entry_id;
            $rightEntryId = $detail->match->matchRight?->entryDetail?->entry_id;

            $hasViolation = false;

            if ($leftEntryId) {
                if (isset($lastFightPerEntry[$leftEntryId])) {
                    $gap = $detail->fight_number - $lastFightPerEntry[$leftEntryId];
                    if ($gap < $minInterval) {
                        $hasViolation = true;
                    }
                }
            }

            if ($rightEntryId) {
                if (isset($lastFightPerEntry[$rightEntryId])) {
                    $gap = $detail->fight_number - $lastFightPerEntry[$rightEntryId];
                    if ($gap < $minInterval) {
                        $hasViolation = true;
                    }
                }
            }

            if ($hasViolation) {
                if ($detail->highlight !== 'red') {
                    $detail->update(['highlight' => 'red']);
                }
            } else {
                if ($detail->highlight === 'red') {
                    $detail->update(['highlight' => null]);
                }
            }

            if ($leftEntryId) {
                $lastFightPerEntry[$leftEntryId] = $detail->fight_number;
            }
            if ($rightEntryId) {
                $lastFightPerEntry[$rightEntryId] = $detail->fight_number;
            }
        }
    }

    public function autofillSchedule(int $scheduleId): array
    {
        return DB::transaction(function () use ($scheduleId) {
            $schedule = $this->scheduleModel
                ->with('derby')
                ->findOrFail($scheduleId);

            $derbyId = $schedule->derby_id;
            $minInterval = max(1, (int) $schedule->min_interval);

            // 1. Get all matched fights for this derby
            $allMatches = $this->match
                ->with([
                    'matchLeft.entryDetail',
                    'matchRight.entryDetail',
                ])
                ->where('derby_id', $derbyId)
                ->where('status', 'MATCHED')
                ->orderBy('match_number', 'asc')
                ->get();

            if ($allMatches->isEmpty()) {
                throw new \Exception("No matched fights found for this derby. Please pair entries in Match Lineup first.");
            }

            // 2. Fetch existing schedule details
            $existingDetails = $this->schedDetail
                ->where('schedule_id', $scheduleId)
                ->with([
                    'match.matchLeft.entryDetail',
                    'match.matchRight.entryDetail',
                ])
                ->orderBy('fight_number', 'asc')
                ->get();

            // 3. Separate fixed vs vacant slots (preserve existing manual assignments)
            $fixedDetails = $existingDetails->filter(fn ($d) => ! is_null($d->match_id));
            $fixedMatchIds = $fixedDetails->pluck('match_id')->all();

            // Map entry fight history from fixed slots: entry_id => [fight_number, ...]
            $fixedEntriesFights = [];
            foreach ($fixedDetails as $detail) {
                $leftId = $detail->match?->matchLeft?->entryDetail?->entry_id;
                $rightId = $detail->match?->matchRight?->entryDetail?->entry_id;

                if ($leftId) {
                    $fixedEntriesFights[$leftId][] = (int) $detail->fight_number;
                }
                if ($rightId) {
                    $fixedEntriesFights[$rightId][] = (int) $detail->fight_number;
                }
            }

            // 4. Identify unassigned matches (exclude matches already assigned to fixed slots)
            $unassignedMatches = $allMatches
                ->reject(fn ($m) => in_array($m->id, $fixedMatchIds))
                ->sortBy(function ($m) {
                    $cat = strtoupper(trim(
                        $m->matchLeft?->entryDetail?->category
                        ?: ($m->matchLeft?->entryDetail?->entry?->category
                        ?: ($m->matchRight?->entryDetail?->category
                        ?: ($m->matchRight?->entryDetail?->entry?->category ?: 'COCK')))
                    ));
                    $p = match($cat) {
                        'STAG 1' => 1,
                        'STAG 2' => 2,
                        'STAG' => 3,
                        'BULLSTAG' => 4,
                        'COCK' => 5,
                        default => 6,
                    };
                    $wt = (int) ($m->matchLeft?->entryDetail?->weight ?? 0);
                    return sprintf('%02d_%06d', $p, $wt);
                })
                ->values();

            if ($unassignedMatches->isEmpty()) {
                // All matches are already assigned to slots. Recalculate violations and return.
                $this->recalculateIntervalViolations($scheduleId);

                $violationCount = $this->schedDetail
                    ->where('schedule_id', $scheduleId)
                    ->where('highlight', 'red')
                    ->count();

                return [
                    'total_scheduled' => 0,
                    'violations'      => $violationCount,
                    'min_interval'    => $minInterval,
                ];
            }

            // 5. Vacant slots
            $vacantDetails = $existingDetails->filter(fn ($d) => is_null($d->match_id))->values();
            $neededSlots = $unassignedMatches->count() - $vacantDetails->count();

            // If existing vacant slots are fewer than unassigned matches, append new slots sequentially
            if ($neededSlots > 0) {
                $gamePerHour = max(1, (int) ($schedule->game_per_hour ?: 4));
                $secondsPerMatch = (int) round(3600 / $gamePerHour);

                $lastDetail = $existingDetails->last();
                if ($lastDetail && $lastDetail->start_time) {
                    $currentTime = Carbon::parse($lastDetail->start_time)->addSeconds($secondsPerMatch);
                    $startDate = $lastDetail->start_date ?: $schedule->schedule_date;
                } else {
                    $currentTime = Carbon::parse($schedule->schedule_time ?: '08:00:00');
                    $startDate = $schedule->schedule_date ?: now()->toDateString();
                }

                $maxFn = (int) ($existingDetails->max('fight_number') ?? 0);
                $newSlots = [];
                for ($i = 1; $i <= $neededSlots; $i++) {
                    $fn = $maxFn + $i;
                    $newSlots[] = [
                        'schedule_id'  => $scheduleId,
                        'fight_number' => $fn,
                        'start_date'   => $startDate,
                        'start_time'   => $currentTime->format('H:i:s'),
                        'created_at'   => now(),
                        'updated_at'   => now(),
                    ];
                    $currentTime->addSeconds($secondsPerMatch);
                }
                $this->schedDetail->insert($newSlots);

                // Reload details and vacant slots
                $existingDetails = $this->schedDetail
                    ->where('schedule_id', $scheduleId)
                    ->orderBy('fight_number', 'asc')
                    ->get();
                $vacantDetails = $existingDetails->filter(fn ($d) => is_null($d->match_id))->values();
            }

            // 6. Prepare match items for solver
            $matchItems = [];
            foreach ($unassignedMatches as $match) {
                $leftEntryId = $match->matchLeft?->entryDetail?->entry_id;
                $rightEntryId = $match->matchRight?->entryDetail?->entry_id;

                if (! $leftEntryId || ! $rightEntryId) {
                    continue;
                }

                $matchItems[] = [
                    'match_id'       => $match->id,
                    'match_number'   => $match->match_number,
                    'left_entry_id'  => $leftEntryId,
                    'right_entry_id' => $rightEntryId,
                ];
            }

            if (empty($matchItems)) {
                throw new \Exception("Unassigned matched fights are missing entry details. Please verify match lineup.");
            }

            // Vacant slot fight numbers to be filled (take only as many as unassigned matches)
            $slotsToFill = $vacantDetails->take(count($matchItems))->pluck('fight_number')->map(fn ($n) => (int) $n)->all();

            // 7. Solve schedule for vacant slots taking fixed slots into account
            $assignmentResult = $this->solveVacantSlots($slotsToFill, $matchItems, $fixedEntriesFights, $minInterval);

            // 8. Update ONLY vacant slots in database (preserving all manual assignments)
            $detailByFn = $existingDetails->keyBy('fight_number');
            $placedCount = 0;

            foreach ($assignmentResult as $fightNum => $assignment) {
                if (isset($detailByFn[$fightNum])) {
                    $detail = $detailByFn[$fightNum];
                    if (is_null($detail->match_id)) {
                        $detail->update([
                            'match_id'  => $assignment['match_id'],
                            'highlight' => null,
                        ]);
                        $placedCount++;
                    }
                }
            }

            // 9. Recalculate violations across ALL schedule details
            $this->recalculateIntervalViolations($scheduleId);

            $violationCount = $this->schedDetail
                ->where('schedule_id', $scheduleId)
                ->where('highlight', 'red')
                ->count();

            return [
                'total_scheduled' => $placedCount,
                'violations'      => $violationCount,
                'min_interval'    => $minInterval,
            ];
        });
    }

    public function solveSchedule(array $matches, int $minInterval): array
    {
        $slots = range(1, count($matches));
        return $this->solveVacantSlots($slots, $matches, [], $minInterval);
    }

    public function solveVacantSlots(array $vacantSlots, array $matches, array $fixedEntriesFights, int $minInterval): array
    {
        $totalFights = count($matches);
        if ($totalFights === 0 || empty($vacantSlots)) {
            return [];
        }

        $bestSchedule = null;
        $bestViolations = PHP_INT_MAX;
        $bestScore = -PHP_INT_MAX;
        $totalPasses = 50;

        for ($pass = 0; $pass <= $totalPasses; $pass++) {
            $isRandomized = ($pass > 0);
            $schedule = $this->generateSingleVacantSchedule($vacantSlots, $matches, $fixedEntriesFights, $minInterval, $isRandomized);

            [$violations, $totalSpacingScore] = $this->evaluateScheduleQuality($schedule, $fixedEntriesFights, $minInterval);

            if ($violations < $bestViolations || ($violations === $bestViolations && $totalSpacingScore > $bestScore)) {
                $bestViolations = $violations;
                $bestScore = $totalSpacingScore;
                $bestSchedule = $schedule;

                if ($violations === 0 && $pass >= 20) {
                    break;
                }
            }
        }

        return $bestSchedule ?: [];
    }

    protected function generateSingleVacantSchedule(
        array $vacantSlots,
        array $matches,
        array $fixedEntriesFights,
        int $minInterval,
        bool $isRandomized = false
    ): array {
        $remainingMatches = $matches;
        $slots = array_values($vacantSlots);
        sort($slots);

        $entryRemaining = [];
        foreach ($remainingMatches as $m) {
            $entryRemaining[$m['left_entry_id']] = ($entryRemaining[$m['left_entry_id']] ?? 0) + 1;
            $entryRemaining[$m['right_entry_id']] = ($entryRemaining[$m['right_entry_id']] ?? 0) + 1;
        }

        $currentFightsPerEntry = [];
        foreach ($fixedEntriesFights as $entryId => $fights) {
            $currentFightsPerEntry[$entryId] = $fights;
        }

        $result = [];

        foreach ($slots as $slot) {
            if (empty($remainingMatches)) {
                break;
            }

            $validCandidates = [];
            $violatingCandidates = [];

            foreach ($remainingMatches as $idx => $match) {
                $leftId = $match['left_entry_id'];
                $rightId = $match['right_entry_id'];

                $leftFights = $currentFightsPerEntry[$leftId] ?? [];
                $rightFights = $currentFightsPerEntry[$rightId] ?? [];

                $leftMinGap = 999999;
                foreach ($leftFights as $f) {
                    $gap = abs($slot - $f);
                    if ($gap < $leftMinGap) {
                        $leftMinGap = $gap;
                    }
                }

                $rightMinGap = 999999;
                foreach ($rightFights as $f) {
                    $gap = abs($slot - $f);
                    if ($gap < $rightMinGap) {
                        $rightMinGap = $gap;
                    }
                }

                $leftValid = ($leftMinGap >= $minInterval);
                $rightValid = ($rightMinGap >= $minInterval);

                $minGap = min($leftMinGap, $rightMinGap);
                $sumGap = $leftMinGap + $rightMinGap;
                $sumRemaining = ($entryRemaining[$leftId] ?? 0) + ($entryRemaining[$rightId] ?? 0);
                $maxRemaining = max($entryRemaining[$leftId] ?? 0, $entryRemaining[$rightId] ?? 0);

                $candidateInfo = [
                    'index'         => $idx,
                    'match'         => $match,
                    'min_gap'       => $minGap,
                    'sum_gap'       => $sumGap,
                    'sum_remaining' => $sumRemaining,
                    'max_remaining' => $maxRemaining,
                ];

                if ($leftValid && $rightValid) {
                    $validCandidates[] = $candidateInfo;
                } else {
                    $violatingCandidates[] = $candidateInfo;
                }
            }

            if (! empty($validCandidates)) {
                usort($validCandidates, function ($a, $b) {
                    if ($a['sum_remaining'] !== $b['sum_remaining']) {
                        return $b['sum_remaining'] <=> $a['sum_remaining'];
                    }
                    if ($a['max_remaining'] !== $b['max_remaining']) {
                        return $b['max_remaining'] <=> $a['max_remaining'];
                    }
                    if ($a['min_gap'] !== $b['min_gap']) {
                        return $b['min_gap'] <=> $a['min_gap'];
                    }
                    return $a['match']['match_number'] <=> $b['match']['match_number'];
                });

                if ($isRandomized && count($validCandidates) > 1) {
                    $topCount = min(3, count($validCandidates));
                    $chosenCandidate = $validCandidates[random_int(0, $topCount - 1)];
                } else {
                    $chosenCandidate = $validCandidates[0];
                }

                $chosenMatch = $chosenCandidate['match'];
                $chosenIdx = $chosenCandidate['index'];
                $isViolating = false;
            } else {
                usort($violatingCandidates, function ($a, $b) {
                    if ($a['min_gap'] !== $b['min_gap']) {
                        return $b['min_gap'] <=> $a['min_gap'];
                    }
                    if ($a['sum_gap'] !== $b['sum_gap']) {
                        return $b['sum_gap'] <=> $a['sum_gap'];
                    }
                    if ($a['sum_remaining'] !== $b['sum_remaining']) {
                        return $b['sum_remaining'] <=> $a['sum_remaining'];
                    }
                    return $a['match']['match_number'] <=> $b['match']['match_number'];
                });

                if ($isRandomized && count($violatingCandidates) > 1) {
                    $topCount = min(2, count($violatingCandidates));
                    $chosenCandidate = $violatingCandidates[random_int(0, $topCount - 1)];
                } else {
                    $chosenCandidate = $violatingCandidates[0];
                }

                $chosenMatch = $chosenCandidate['match'];
                $chosenIdx = $chosenCandidate['index'];
                $isViolating = true;
            }

            $result[$slot] = [
                'fight_number'   => $slot,
                'match_id'       => $chosenMatch['match_id'],
                'left_entry_id'  => $chosenMatch['left_entry_id'],
                'right_entry_id' => $chosenMatch['right_entry_id'],
                'highlight'      => $isViolating ? 'red' : null,
            ];

            $leftId = $chosenMatch['left_entry_id'];
            $rightId = $chosenMatch['right_entry_id'];

            $currentFightsPerEntry[$leftId][] = $slot;
            $currentFightsPerEntry[$rightId][] = $slot;

            $entryRemaining[$leftId] = max(0, ($entryRemaining[$leftId] ?? 1) - 1);
            $entryRemaining[$rightId] = max(0, ($entryRemaining[$rightId] ?? 1) - 1);

            unset($remainingMatches[$chosenIdx]);
            $remainingMatches = array_values($remainingMatches);
        }

        return $result;
    }

    protected function evaluateScheduleQuality(array $schedule, array $fixedEntriesFights, int $minInterval): array
    {
        $allFightsPerEntry = [];
        foreach ($fixedEntriesFights as $entryId => $fights) {
            $allFightsPerEntry[$entryId] = $fights;
        }

        foreach ($schedule as $slot) {
            $allFightsPerEntry[$slot['left_entry_id']][] = $slot['fight_number'];
            $allFightsPerEntry[$slot['right_entry_id']][] = $slot['fight_number'];
        }

        $violations = 0;
        $totalSpacingScore = 0;

        foreach ($allFightsPerEntry as $fights) {
            if (count($fights) < 2) {
                continue;
            }
            sort($fights);
            $cnt = count($fights);
            for ($i = 0; $i < $cnt - 1; $i++) {
                $gap = $fights[$i + 1] - $fights[$i];
                if ($gap < $minInterval) {
                    $violations++;
                }
                $totalSpacingScore += min($gap, 20);
            }
        }

        return [$violations, $totalSpacingScore];
    }

    public function getIndividualScheduleData(int $scheduleId, ?int $entryId = null): array
    {
        $schedule = $this->scheduleModel
            ->with([
                'derby.type',
                'scheduleDetails' => function ($query) {
                    $query->whereNotNull('match_id')
                        ->orderBy('fight_number', 'asc')
                        ->with([
                            'match.matchLeft.entryDetail.entry',
                            'match.matchRight.entryDetail.entry',
                        ]);
                },
            ])
            ->findOrFail($scheduleId);

        $derby = $schedule->derby;

        $entriesQuery = Entry::query()
            ->where('derby_id', $schedule->derby_id)
            ->with('entryDetails');

        if ($entryId) {
            $entriesQuery->where('id', $entryId);
        }

        $entries = $entriesQuery->orderBy('entry_name', 'asc')->get();

        // Build a map of entry_detail_id => schedule info for this schedule
        $detailFightsMap = [];
        foreach ($schedule->scheduleDetails as $detail) {
            $match = $detail->match;
            if (! $match) {
                continue;
            }

            $left = $match->matchLeft?->entryDetail;
            $right = $match->matchRight?->entryDetail;

            if ($left) {
                $detailFightsMap[$left->id] = [
                    'fight_number' => $detail->fight_number,
                    'start_time'   => $detail->start_time ? Carbon::parse($detail->start_time)->format('h:i A') : '-',
                    'start_date'   => $detail->start_date ? Carbon::parse($detail->start_date)->format('M d, Y') : null,
                ];
            }
            if ($right) {
                $detailFightsMap[$right->id] = [
                    'fight_number' => $detail->fight_number,
                    'start_time'   => $detail->start_time ? Carbon::parse($detail->start_time)->format('h:i A') : '-',
                    'start_date'   => $detail->start_date ? Carbon::parse($detail->start_date)->format('M d, Y') : null,
                ];
            }
        }

        $entriesData = $entries->map(function ($entry) use ($detailFightsMap) {
            $cocks = $entry->entryDetails->values()->map(function ($detail, $index) use ($detailFightsMap, $entry) {
                $fightInfo = $detailFightsMap[$detail->id] ?? null;
                return [
                    'id'           => $detail->id,
                    'entry_no'     => $index + 1,
                    'fight_number' => $fightInfo['fight_number'] ?? null,
                    'start_time'   => $fightInfo['start_time'] ?? '-',
                    'start_date'   => $fightInfo['start_date'] ?? null,
                    'weight'       => $detail->weight ?: '-',
                    'wing_band'    => $detail->wing_band ?: '-',
                    'category'     => !empty($detail->category) ? $detail->category : ($entry->category ?: '-'),
                    'leg_band'     => $detail->leg_band ?? '',
                ];
            })->sortBy('entry_no')->values()->toArray();

            return [
                'entry_id'      => $entry->id,
                'entry_name'    => $entry->entry_name,
                'category'      => $entry->category ?? '-',
                'owner'         => $entry->owner,
                'place'         => $entry->place,
                'total_entries' => count($cocks),
                'total_fights'  => count(array_filter($cocks, fn ($c) => ! empty($c['fight_number']))),
                'cocks'         => $cocks,
                'fights'        => $cocks,
            ];
        })
            ->filter(function ($item) use ($entryId) {
                return $entryId ? true : (count($item['cocks']) > 0 || count($item['fights']) > 0);
            })
            ->values()
            ->toArray();

        return [
            'schedule' => [
                'id'            => $schedule->id,
                'reference'     => $schedule->reference,
                'date'          => $schedule->schedule_date ? Carbon::parse($schedule->schedule_date)->format('F d, Y') : 'N/A',
                'time'          => $schedule->schedule_time ? Carbon::parse($schedule->schedule_time)->format('h:i A') : 'N/A',
                'game_per_hour' => $schedule->game_per_hour,
                'min_interval'  => $schedule->min_interval,
                'remarks'       => $schedule->remarks,
                'status'        => $schedule->status,
            ],
            'derby' => [
                'id'          => $derby?->id,
                'title'       => $derby?->title ?? 'Derby Event',
                'description' => $derby?->description,
                'type'        => $derby?->type?->value ?? 'N/A',
                'max_entry'   => $derby?->max_entry ?? 0,
            ],
            'generated_at' => Carbon::now()->format('F d, Y h:i A'),
            'entries'      => $entriesData,
            'is_single'    => ! empty($entryId),
        ];
    }

    public function getScheduleExportData(int $scheduleId): array
    {
        $schedule = $this->scheduleModel
            ->with([
                'derby.type',
                'derby.preparedBy',
                'derby.entries',
                'scheduleDetails' => function ($query) {
                    $query->whereNotNull('match_id')
                        ->orderBy('fight_number', 'asc')
                        ->with([
                            'match.matchLeft.entryDetail.entry',
                            'match.matchRight.entryDetail.entry',
                            'match.matchDetails.entryDetail.entry',
                        ]);
                },
            ])
            ->findOrFail($scheduleId);

        $derby = $schedule->derby;

        $fights = $schedule->scheduleDetails->map(function ($detail) {
            $match = $detail->match;

            $left = $match?->matchLeft?->entryDetail ?? $match?->matchDetails?->firstWhere('position', 'LEFT')?->entryDetail;
            $right = $match?->matchRight?->entryDetail ?? $match?->matchDetails?->firstWhere('position', 'RIGHT')?->entryDetail;

            $leftEntry = $left?->entry;
            $rightEntry = $right?->entry;

            $leftWeight = $left?->weight ?? 0;
            $rightWeight = $right?->weight ?? 0;
            $gap = ($left && $right) ? abs($leftWeight - $rightWeight) : 0;

            return [
                'fight_number'       => $detail->fight_number,
                'match_id'           => $detail->match_id,
                'match_no'           => $match?->match_number,
                'start_time'         => $detail->start_time ? Carbon::parse($detail->start_time)->format('h:i A') : '-',
                'start_date'         => $detail->start_date ? Carbon::parse($detail->start_date)->format('M d, Y') : null,
                'highlight'          => $detail->highlight,
                'remarks'            => $detail->remarks,
                'left_entry_name'    => $leftEntry?->entry_name ?? 'TBD',
                'left_owner'         => $leftEntry?->owner ?? '',
                'left_place'         => $leftEntry?->place ?? '',
                'left_wing_band'     => $left?->wing_band ?? '-',
                'left_weight'        => $leftWeight ?: '-',
                'right_entry_name'   => $rightEntry?->entry_name ?? 'TBD',
                'right_owner'        => $rightEntry?->owner ?? '',
                'right_place'        => $rightEntry?->place ?? '',
                'right_wing_band'    => $right?->wing_band ?? '-',
                'right_weight'       => $rightWeight ?: '-',
                'weight_gap'         => $gap,
            ];
        })->toArray();

        return [
            'schedule' => [
                'id'            => $schedule->id,
                'reference'     => $schedule->reference,
                'date'          => $schedule->schedule_date ? Carbon::parse($schedule->schedule_date)->format('F d, Y') : 'N/A',
                'time'          => $schedule->schedule_time ? Carbon::parse($schedule->schedule_time)->format('h:i A') : 'N/A',
                'game_per_hour' => $schedule->game_per_hour,
                'min_interval'  => $schedule->min_interval,
                'remarks'       => $schedule->remarks,
                'status'        => $schedule->status,
                'total_fights'  => count($fights),
            ],
            'derby' => [
                'id'            => $derby?->id,
                'title'         => $derby?->title ?? 'Derby Event',
                'description'   => $derby?->description,
                'type'          => $derby?->type?->value ?? 'N/A',
                'max_entry'     => $derby?->max_entry ?? 0,
                'prepared_by'   => $derby?->preparedBy?->name ?? 'N/A',
                'total_entries' => $derby?->entries?->count() ?? 0,
            ],
            'generated_at' => Carbon::now()->format('F d, Y h:i A'),
            'fights'       => $fights,
        ];
    }

    public function getBlankScheduleExportData(int $scheduleId): array
    {
        $schedule = $this->scheduleModel
            ->with([
                'derby.type',
                'derby.preparedBy',
                'derby.entries',
                'scheduleDetails' => function ($query) {
                    $query->orderBy('fight_number', 'asc');
                },
            ])
            ->findOrFail($scheduleId);

        $derby = $schedule->derby;

        $fights = $schedule->scheduleDetails->map(function ($detail) {
            return [
                'fight_number'       => $detail->fight_number,
                'match_id'           => null,
                'match_no'           => '',
                'start_time'         => $detail->start_time ? Carbon::parse($detail->start_time)->format('h:i A') : '-',
                'start_date'         => $detail->start_date ? Carbon::parse($detail->start_date)->format('M d, Y') : null,
                'highlight'          => null,
                'remarks'            => '',
                'left_entry_name'    => '',
                'left_owner'         => '',
                'left_place'         => '',
                'left_wing_band'     => '',
                'left_weight'        => '',
                'right_entry_name'   => '',
                'right_owner'        => '',
                'right_place'        => '',
                'right_wing_band'    => '',
                'right_weight'       => '',
                'weight_gap'         => '',
            ];
        })->toArray();

        return [
            'schedule' => [
                'id'            => $schedule->id,
                'reference'     => $schedule->reference,
                'date'          => $schedule->schedule_date ? Carbon::parse($schedule->schedule_date)->format('F d, Y') : 'N/A',
                'time'          => $schedule->schedule_time ? Carbon::parse($schedule->schedule_time)->format('h:i A') : 'N/A',
                'game_per_hour' => $schedule->game_per_hour,
                'min_interval'  => $schedule->min_interval,
                'remarks'       => $schedule->remarks,
                'status'        => $schedule->status,
                'total_fights'  => count($fights),
            ],
            'derby' => [
                'id'            => $derby?->id,
                'title'         => $derby?->title ?? 'Derby Event',
                'description'   => $derby?->description,
                'type'          => $derby?->type?->value ?? 'N/A',
                'max_entry'     => $derby?->max_entry ?? 0,
                'prepared_by'   => $derby?->preparedBy?->name ?? 'N/A',
                'total_entries' => $derby?->entries?->count() ?? 0,
            ],
            'generated_at' => Carbon::now()->format('F d, Y h:i A'),
            'fights'       => $fights,
            'is_blank'     => true,
        ];
    }

    public function resetSchedule(int $schedule_id): Schedule
    {
        return DB::transaction(function () use ($schedule_id) {
            // 1. Fetch the ScheduleDetails to delete them (as you were doing)
            $details = $this->schedDetail
                ->where('schedule_id', $schedule_id)
                ->get();



            DB::update("
                UPDATE schedule_details 
                SET match_id = null,
                highlight = null
                WHERE schedule_id = ? 
            ", [$schedule_id]);
            $schedule = Schedule::findOrFail($schedule_id);

            return $schedule;
        });
    }

    public function cancelSchedule(int $sched_id): Schedule
    {
        return DB::transaction(function () use ($sched_id) {
            $sched = $this->scheduleModel->findOrFail($sched_id);

            if ($sched->status == 'CANCELLED') {
                throw new \Exception("Schedule already cancelled no action applied.");
            } elseif ($sched->status == 'CLOSED') {
                throw new \Exception("Schedule already closed, cannot cancelled.");
            }

            $sched->update(['status' => 'CANCELLED']);

            return $sched;
        });
    }

    public function removeFromScheduleEntry(array $data): Schedule
    {
        return DB::transaction(function () use ($data) {
            DB::update("
                UPDATE schedule_details 
                SET match_id = null,
                highlight = null
                WHERE schedule_id = ? 
                AND match_id = ?
            ", [$data['schedule_id'], $data['match_id']]);

            $this->recalculateIntervalViolations((int) $data['schedule_id']);

            $schedule = Schedule::findOrFail($data['schedule_id']);

            return $schedule;
        });
    }
}
