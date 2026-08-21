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

            // 1. Get all matched matches for this derby
            $matches = $this->match
                ->with([
                    'matchLeft.entryDetail',
                    'matchRight.entryDetail',
                ])
                ->where('derby_id', $derbyId)
                ->where('status', 'MATCHED')
                ->orderBy('match_number', 'asc')
                ->get();

            if ($matches->isEmpty()) {
                throw new \Exception("No matched fights found for this derby. Please pair entries in Match Lineup first.");
            }

            // 2. Ensure schedule details slots exist for all matches
            $existingDetails = $this->schedDetail
                ->where('schedule_id', $scheduleId)
                ->orderBy('fight_number', 'asc')
                ->get();

            $matchCount = $matches->count();
            $existingCount = $existingDetails->count();

            if ($existingCount < $matchCount) {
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

                $newSlots = [];
                for ($fn = $existingCount + 1; $fn <= $matchCount; $fn++) {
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

                $existingDetails = $this->schedDetail
                    ->where('schedule_id', $scheduleId)
                    ->orderBy('fight_number', 'asc')
                    ->get();
            }

            // 3. Prepare match items for solver
            $matchItems = [];
            foreach ($matches as $match) {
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
                throw new \Exception("Matched fights are missing entry details. Please verify match lineup.");
            }

            // 4. Run solver algorithm
            $scheduledResult = $this->solveSchedule($matchItems, $minInterval);

            // 5. Update schedule details in DB
            $violationCount = 0;
            $scheduledCount = 0;

            foreach ($existingDetails as $detail) {
                $fn = $detail->fight_number;
                if (isset($scheduledResult[$fn])) {
                    $assignment = $scheduledResult[$fn];
                    $detail->update([
                        'match_id'  => $assignment['match_id'],
                        'highlight' => $assignment['highlight'],
                    ]);

                    if ($assignment['highlight'] === 'red') {
                        $violationCount++;
                    }
                    $scheduledCount++;
                } else {
                    $detail->update([
                        'match_id'  => null,
                        'highlight' => null,
                    ]);
                }
            }

            return [
                'total_scheduled' => $scheduledCount,
                'violations'      => $violationCount,
                'min_interval'    => $minInterval,
            ];
        });
    }

    public function solveSchedule(array $matches, int $minInterval): array
    {
        $totalFights = count($matches);
        if ($totalFights === 0) {
            return [];
        }

        $bestSchedule = null;
        $bestViolations = PHP_INT_MAX;
        $totalPasses = 50;

        for ($pass = 0; $pass <= $totalPasses; $pass++) {
            $isRandomized = ($pass > 0);
            $schedule = $this->generateSingleSchedule($matches, $minInterval, $isRandomized);

            $violations = 0;
            foreach ($schedule as $slot) {
                if ($slot['highlight'] === 'red') {
                    $violations++;
                }
            }

            if ($violations < $bestViolations) {
                $bestViolations = $violations;
                $bestSchedule = $schedule;

                if ($violations === 0) {
                    break;
                }
            }
        }

        return $bestSchedule ?: [];
    }

    protected function generateSingleSchedule(array $matches, int $minInterval, bool $isRandomized = false): array
    {
        $remainingMatches = $matches;
        $totalFights = count($matches);

        $entryRemaining = [];
        foreach ($remainingMatches as $m) {
            $entryRemaining[$m['left_entry_id']] = ($entryRemaining[$m['left_entry_id']] ?? 0) + 1;
            $entryRemaining[$m['right_entry_id']] = ($entryRemaining[$m['right_entry_id']] ?? 0) + 1;
        }

        $lastFightSlot = [];
        $result = [];

        for ($slot = 1; $slot <= $totalFights; $slot++) {
            $validCandidates = [];
            $violatingCandidates = [];

            foreach ($remainingMatches as $idx => $match) {
                $leftId = $match['left_entry_id'];
                $rightId = $match['right_entry_id'];

                $leftLast = $lastFightSlot[$leftId] ?? null;
                $rightLast = $lastFightSlot[$rightId] ?? null;

                $leftGap = ($leftLast === null) ? 999999 : ($slot - $leftLast);
                $rightGap = ($rightLast === null) ? 999999 : ($slot - $rightLast);

                $leftValid = ($leftLast === null) || ($leftGap >= $minInterval);
                $rightValid = ($rightLast === null) || ($rightGap >= $minInterval);

                $minGap = min($leftGap, $rightGap);
                $sumGap = $leftGap + $rightGap;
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
                'fight_number' => $slot,
                'match_id'     => $chosenMatch['match_id'],
                'highlight'    => $isViolating ? 'red' : null,
            ];

            $leftId = $chosenMatch['left_entry_id'];
            $rightId = $chosenMatch['right_entry_id'];

            $lastFightSlot[$leftId] = $slot;
            $lastFightSlot[$rightId] = $slot;

            $entryRemaining[$leftId] = max(0, ($entryRemaining[$leftId] ?? 1) - 1);
            $entryRemaining[$rightId] = max(0, ($entryRemaining[$rightId] ?? 1) - 1);

            unset($remainingMatches[$chosenIdx]);
            $remainingMatches = array_values($remainingMatches);
        }

        return $result;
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
            $cocks = $entry->entryDetails->map(function ($detail) use ($detailFightsMap) {
                $fightInfo = $detailFightsMap[$detail->id] ?? null;
                return [
                    'id'           => $detail->id,
                    'fight_number' => $fightInfo['fight_number'] ?? null,
                    'start_time'   => $fightInfo['start_time'] ?? '-',
                    'start_date'   => $fightInfo['start_date'] ?? null,
                    'weight'       => $detail->weight ?: '-',
                    'wing_band'    => $detail->wing_band ?: '-',
                    'leg_band'     => $detail->leg_band ?? '',
                ];
            })->sortBy(function ($cock) {
                return $cock['fight_number'] !== null ? (int) $cock['fight_number'] : 999999;
            })->values()->toArray();

            return [
                'entry_id'      => $entry->id,
                'entry_name'    => $entry->entry_name,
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
