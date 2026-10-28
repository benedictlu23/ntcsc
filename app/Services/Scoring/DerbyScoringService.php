<?php

namespace App\Services\Scoring;

use App\Models\Derby\Derby;
use App\Models\DerbyEntry\Entry;
use App\Models\DerbyMatchUp\MatchUp;
use App\Models\DerbySchedule\Schedule;
use App\Models\DerbySchedule\ScheduleDetail;
use App\Models\Scoring\DerbyResult;
use App\Models\Scoring\DerbyResultLog;
use App\Models\Scoring\DerbyScoringRule;
use App\Events\Scoring\DerbyScoringUpdated;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class DerbyScoringService
{
    protected Derby $derbyModel;

    protected MatchUp $matchModel;

    protected DerbyResult $resultModel;

    protected DerbyScoringRule $scoringRuleModel;

    protected DerbyResultLog $resultLogModel;

    public function __construct(
        Derby $derbyModel,
        MatchUp $matchModel,
        DerbyResult $resultModel,
        DerbyScoringRule $scoringRuleModel,
        DerbyResultLog $resultLogModel
    ) {
        $this->derbyModel = $derbyModel;
        $this->matchModel = $matchModel;
        $this->resultModel = $resultModel;
        $this->scoringRuleModel = $scoringRuleModel;
        $this->resultLogModel = $resultLogModel;
    }

    /**
     * Retrieve or initialize the scoring rules for a derby.
     */
    public function getOrCreateRules(int $derbyId, ?int $userId = null): DerbyScoringRule
    {
        return $this->scoringRuleModel->firstOrCreate(
            ['derby_id' => $derbyId],
            [
                'win_points' => 1.00,
                'draw_points' => 0.50,
                'loss_points' => 0.00,
                'no_contest_points' => 0.00,
                'tie_breaker_rule' => 'CO_CHAMPIONS',
                'is_published' => false,
                'created_by' => $userId,
            ]
        );
    }

    /**
     * Update the scoring rules and publication status for a derby.
     */
    public function updateRules(int $derbyId, array $data, ?int $userId = null): DerbyScoringRule
    {
        $rules = DB::transaction(function () use ($derbyId, $data, $userId) {
            $rules = $this->getOrCreateRules($derbyId, $userId);

            if ($rules->is_locked) {
                $disallowedFields = ['win_points', 'draw_points', 'loss_points', 'no_contest_points', 'tie_breaker_rule'];
                foreach ($disallowedFields as $field) {
                    if (array_key_exists($field, $data) && (string) $data[$field] !== (string) $rules->$field) {
                        throw new InvalidArgumentException('Cannot modify scoring rules on an officially locked derby.');
                    }
                }
            }

            $isPublished = isset($data['is_published']) ? (bool) $data['is_published'] : $rules->is_published;
            $publishedAt = $rules->published_at;

            if ($isPublished && ! $rules->is_published) {
                $publishedAt = now();

                // Delete any stale arena state so it gets freshly recreated
                // with the correct active_schedule_detail_id from the current schedule.
                \App\Models\Arena\DerbyArenaState::where('derby_id', $derbyId)->delete();
            } elseif (! $isPublished) {
                $publishedAt = null;
            }

            $rules->update([
                'win_points' => $data['win_points'] ?? $rules->win_points,
                'draw_points' => $data['draw_points'] ?? $rules->draw_points,
                'loss_points' => $data['loss_points'] ?? $rules->loss_points,
                'no_contest_points' => $data['no_contest_points'] ?? $rules->no_contest_points,
                'tie_breaker_rule' => $data['tie_breaker_rule'] ?? $rules->tie_breaker_rule,
                'is_published' => $isPublished,
                'published_at' => $publishedAt,
            ]);

            return $rules->fresh();
        });

        $this->broadcastUpdate($derbyId, 'RULES_UPDATED');

        return $rules;
    }

    /**
     * Record an official match result (draft or pending confirmation).
     */
    public function recordResult(int $matchId, array $data, ?int $userId = null, ?string $ipAddress = null): DerbyResult
    {
        $savedResult = DB::transaction(function () use ($matchId, $data, $userId, $ipAddress) {
            $match = $this->matchModel
                ->with(['matchDetails.entryDetail.entry'])
                ->lockForUpdate()
                ->findOrFail($matchId);

            $this->assertDerbyNotLocked((int) $match->derby_id);

            if ($match->status !== 'MATCHED' || $match->matchDetails->count() < 2) {
                throw new InvalidArgumentException('Cannot record result: Match must have both LEFT and RIGHT participants.');
            }

            if (isset($data['derby_id']) && (int) $data['derby_id'] !== (int) $match->derby_id) {
                throw new InvalidArgumentException('Match does not belong to the selected derby.');
            }

            $validPositions = ['LEFT', 'RIGHT', 'DRAW', 'NO_CONTEST', 'CANCELLED', 'CARRY_OVER'];
            $winningPosition = $data['winning_position'] ?? null;

            if (! in_array($winningPosition, $validPositions, true)) {
                throw new InvalidArgumentException("Invalid winning position: {$winningPosition}");
            }

            $winningEntryId = $this->resolveWinningEntryId($match, $winningPosition);
            $status = $data['status'] ?? 'PENDING_CONFIRMATION';

            $existingResult = $this->resultModel
                ->where('match_id', $matchId)
                ->lockForUpdate()
                ->first();

            if ($existingResult) {
                if ($existingResult->isConfirmed()) {
                    throw new InvalidArgumentException('Match already has a confirmed result. Use correctResult() to submit corrections.');
                }

                $oldValues = $existingResult->toArray();

                $existingResult->update([
                    'winning_position' => $winningPosition,
                    'winning_entry_id' => $winningEntryId,
                    'status' => $status,
                    'fight_duration_seconds' => $data['fight_duration_seconds'] ?? $existingResult->fight_duration_seconds,
                    'remarks' => $data['remarks'] ?? $existingResult->remarks,
                    'recorded_by' => $userId ?? $existingResult->recorded_by,
                ]);

                $this->resultLogModel->create([
                    'result_id' => $existingResult->id,
                    'match_id' => $match->id,
                    'user_id' => $userId,
                    'action' => 'UPDATED_DRAFT',
                    'old_values' => $oldValues,
                    'new_values' => $existingResult->fresh()->toArray(),
                    'reason' => $data['reason'] ?? 'Updated pending result submission',
                    'ip_address' => $ipAddress,
                ]);

                return $existingResult->fresh();
            }

            $result = $this->resultModel->create([
                'derby_id' => $match->derby_id,
                'match_id' => $match->id,
                'winning_position' => $winningPosition,
                'winning_entry_id' => $winningEntryId,
                'status' => $status,
                'fight_duration_seconds' => $data['fight_duration_seconds'] ?? null,
                'remarks' => $data['remarks'] ?? null,
                'recorded_by' => $userId,
            ]);

            $this->resultLogModel->create([
                'result_id' => $result->id,
                'match_id' => $match->id,
                'user_id' => $userId,
                'action' => 'RECORDED',
                'new_values' => $result->toArray(),
                'reason' => $data['reason'] ?? 'Initial result entry',
                'ip_address' => $ipAddress,
            ]);

            return $result;
        });

        $this->broadcastUpdate((int) $savedResult->derby_id, 'RECORDED', $savedResult->id);

        return $savedResult;
    }

    /**
     * Confirm a match result, officially admitting it to tournament standings.
     */
    public function confirmResult(int $resultId, ?int $userId = null, ?string $ipAddress = null): DerbyResult
    {
        $confirmedResult = DB::transaction(function () use ($resultId, $userId, $ipAddress) {
            $result = $this->resultModel->lockForUpdate()->findOrFail($resultId);

            $this->assertDerbyNotLocked((int) $result->derby_id);

            if ($result->isConfirmed()) {
                return $result;
            }

            $oldValues = $result->toArray();

            $result->update([
                'status' => 'CONFIRMED',
                'confirmed_by' => $userId,
                'confirmed_at' => now(),
            ]);

            $this->resultLogModel->create([
                'result_id' => $result->id,
                'match_id' => $result->match_id,
                'user_id' => $userId,
                'action' => 'CONFIRMED',
                'old_values' => $oldValues,
                'new_values' => $result->fresh()->toArray(),
                'reason' => 'Official referee confirmation',
                'ip_address' => $ipAddress,
            ]);

            $freshResult = $result->fresh();

            // Notify Arena Queue Service to finalize jump-offs and restore paused fights
            try {
                app(\App\Services\Arena\ArenaQueueService::class)->handleResultConfirmed($freshResult, $userId);
            } catch (\Throwable $e) {
                logger()->warning('Arena queue handler on confirmed result skipped: ' . $e->getMessage());
            }

            return $freshResult;
        });

        $this->broadcastUpdate((int) $confirmedResult->derby_id, 'CONFIRMED', $confirmedResult->id);

        return $confirmedResult;
    }

    /**
     * Submit an authorized correction to an existing result with mandatory audit reason.
     */
    public function correctResult(
        int $resultId,
        array $data,
        ?int $userId = null,
        string $reason = '',
        ?string $ipAddress = null
    ): DerbyResult {
        $trimmedReason = trim($reason);
        if (empty($trimmedReason)) {
            throw new InvalidArgumentException('A documented reason is required to correct a match result.');
        }

        $correctedResult = DB::transaction(function () use ($resultId, $data, $userId, $trimmedReason, $ipAddress) {
            $result = $this->resultModel
                ->with(['match.matchDetails.entryDetail.entry'])
                ->lockForUpdate()
                ->findOrFail($resultId);

            $this->assertDerbyNotLocked((int) $result->derby_id);

            $oldValues = $result->toArray();

            $winningPosition = $data['winning_position'] ?? $result->winning_position;
            $winningEntryId = $this->resolveWinningEntryId($result->match, $winningPosition);

            $result->update([
                'winning_position' => $winningPosition,
                'winning_entry_id' => $winningEntryId,
                'fight_duration_seconds' => array_key_exists('fight_duration_seconds', $data)
                    ? $data['fight_duration_seconds']
                    : $result->fight_duration_seconds,
                'remarks' => $data['remarks'] ?? $result->remarks,
                'status' => $data['status'] ?? 'CONFIRMED',
                'confirmed_by' => $userId ?? $result->confirmed_by,
                'confirmed_at' => now(),
            ]);

            $this->resultLogModel->create([
                'result_id' => $result->id,
                'match_id' => $result->match_id,
                'user_id' => $userId,
                'action' => 'CORRECTED',
                'old_values' => $oldValues,
                'new_values' => $result->fresh()->toArray(),
                'reason' => $trimmedReason,
                'ip_address' => $ipAddress,
            ]);

            return $result->fresh();
        });

        $this->broadcastUpdate((int) $correctedResult->derby_id, 'CORRECTED', $correctedResult->id);

        return $correctedResult;
    }

    /**
     * Mark a result as disputed, suspending it from official standings.
     */
    public function disputeResult(
        int $resultId,
        ?int $userId = null,
        string $reason = '',
        ?string $ipAddress = null
    ): DerbyResult {
        $trimmedReason = trim($reason);
        if (empty($trimmedReason)) {
            throw new InvalidArgumentException('A documented reason is required to flag a result as disputed.');
        }

        $disputedResult = DB::transaction(function () use ($resultId, $userId, $trimmedReason, $ipAddress) {
            $result = $this->resultModel->lockForUpdate()->findOrFail($resultId);

            $this->assertDerbyNotLocked((int) $result->derby_id);

            $oldValues = $result->toArray();

            $result->update([
                'status' => 'DISPUTED',
            ]);

            $this->resultLogModel->create([
                'result_id' => $result->id,
                'match_id' => $result->match_id,
                'user_id' => $userId,
                'action' => 'DISPUTED',
                'old_values' => $oldValues,
                'new_values' => $result->fresh()->toArray(),
                'reason' => $trimmedReason,
                'ip_address' => $ipAddress,
            ]);

            return $result->fresh();
        });

        $this->broadcastUpdate((int) $disputedResult->derby_id, 'DISPUTED', $disputedResult->id);

        return $disputedResult;
    }

    /**
     * Void a result entirely with mandatory audit reason.
     */
    public function voidResult(
        int $resultId,
        ?int $userId = null,
        string $reason = '',
        ?string $ipAddress = null
    ): DerbyResult {
        $trimmedReason = trim($reason);
        if (empty($trimmedReason)) {
            throw new InvalidArgumentException('A documented reason is required to void a match result.');
        }

        $voidedResult = DB::transaction(function () use ($resultId, $userId, $trimmedReason, $ipAddress) {
            $result = $this->resultModel->lockForUpdate()->findOrFail($resultId);

            $this->assertDerbyNotLocked((int) $result->derby_id);
            $oldValues = $result->toArray();

            $result->update([
                'status' => 'VOIDED',
            ]);

            $this->resultLogModel->create([
                'result_id' => $result->id,
                'match_id' => $result->match_id,
                'user_id' => $userId,
                'action' => 'VOIDED',
                'old_values' => $oldValues,
                'new_values' => $result->fresh()->toArray(),
                'reason' => $trimmedReason,
                'ip_address' => $ipAddress,
            ]);

            return $result->fresh();
        });

        $this->broadcastUpdate((int) $voidedResult->derby_id, 'VOIDED', $voidedResult->id);

        return $voidedResult;
    }

    /**
     * Swap Meron (LEFT) and Wala (RIGHT) positions for a match.
     *
     * Inverts the participant positions in match_details, updates existing
     * result winning entry references and audit logs, clears scoring caches,
     * and broadcasts real-time WebSocket update for Gallera Monitor, Public Arena,
     * Standings, and Scoring Dashboard.
     */
    public function swapMatchPosition(int $matchId, ?int $userId = null, ?string $reason = null, ?string $ipAddress = null): MatchUp
    {
        $swappedMatch = DB::transaction(function () use ($matchId, $userId, $reason, $ipAddress) {
            $match = $this->matchModel
                ->with([
                    'derby.scoringRule',
                    'matchLeft.entryDetail.entry',
                    'matchRight.entryDetail.entry',
                    'result',
                ])
                ->lockForUpdate()
                ->findOrFail($matchId);

            $this->assertDerbyNotLocked((int) $match->derby_id);

            $leftSide = $match->matchLeft;
            $rightSide = $match->matchRight;

            if (! $leftSide || ! $rightSide) {
                throw new InvalidArgumentException("Cannot swap positions: Match must have both LEFT (Meron) and RIGHT (Wala) participants.");
            }

            // Invert positions
            $leftSide->update(['position' => 'RIGHT']);
            $rightSide->update(['position' => 'LEFT']);

            // If a result exists, update winning_entry_id and write an audit log
            $result = $match->result;
            if ($result) {
                $oldWinningEntryId = $result->winning_entry_id;
                $newWinningEntryId = $oldWinningEntryId;

                // When positions swap:
                // Previous rightSide is now LEFT (Meron). Previous leftSide is now RIGHT (Wala).
                // If LEFT won, the winner is now the new LEFT entry (former rightSide).
                // If RIGHT won, the winner is now the new RIGHT entry (former leftSide).
                if ($result->winning_position === 'LEFT') {
                    $newWinningEntryId = $rightSide->entryDetail?->entry_id;
                    $result->update(['winning_entry_id' => $newWinningEntryId]);
                } elseif ($result->winning_position === 'RIGHT') {
                    $newWinningEntryId = $leftSide->entryDetail?->entry_id;
                    $result->update(['winning_entry_id' => $newWinningEntryId]);
                }

                $this->resultLogModel->create([
                    'result_id' => $result->id,
                    'match_id' => $match->id,
                    'user_id' => $userId,
                    'action' => 'CORRECTED',
                    'reason' => $reason ?: 'Positions swapped (Meron ⇄ Wala)',
                    'old_values' => [
                        'left_entry_id' => $leftSide->entryDetail?->entry_id,
                        'right_entry_id' => $rightSide->entryDetail?->entry_id,
                        'winning_entry_id' => $oldWinningEntryId,
                    ],
                    'new_values' => [
                        'left_entry_id' => $rightSide->entryDetail?->entry_id,
                        'right_entry_id' => $leftSide->entryDetail?->entry_id,
                        'winning_entry_id' => $newWinningEntryId,
                    ],
                    'ip_address' => $ipAddress,
                ]);
            }

            return $match->fresh(['matchLeft.entryDetail.entry', 'matchRight.entryDetail.entry', 'result']);
        });

        // Broadcast realtime update to Gallera Monitor, Public Arena Display, Standings, and Scoring Dashboard
        $this->broadcastUpdate((int) $swappedMatch->derby_id, 'SWAPPED', $swappedMatch->result?->id);

        return $swappedMatch;
    }

    /**
     * Resolve the winning Entry ID from a match and winning position.
     */
    protected function resolveWinningEntryId(MatchUp $match, ?string $position): ?int
    {
        if ($position === 'LEFT') {
            $leftSide = $match->matchDetails->firstWhere('position', 'LEFT');

            return $leftSide?->entryDetail?->entry_id;
        }

        if ($position === 'RIGHT') {
            $rightSide = $match->matchDetails->firstWhere('position', 'RIGHT');

            return $rightSide?->entryDetail?->entry_id;
        }

        return null;
    }

    /**
     * Calculate official tournament standings from confirmed results.
     *
     * @return array<int, array{
     *     rank: int|string,
     *     entry_id: int,
     *     entry_name: string,
     *     owner: string,
     *     place: ?string,
     *     category: ?string,
     *     fights_count: int,
     *     wins: int,
     *     draws: int,
     *     losses: int,
     *     no_contest: int,
     *     cancelled: int,
     *     points: float,
     *     total_duration_seconds: int,
     *     is_tied: bool
     * }>
     */
    public function calculateStandings(int $derbyId, ?string $categoryFilter = null): array
    {
        $cacheKey = "derby_standings_{$derbyId}_".($categoryFilter ?: 'all');

        return Cache::remember($cacheKey, 300, function () use ($derbyId, $categoryFilter) {
            $rules = $this->getOrCreateRules($derbyId);
            $winPts = (float) $rules->win_points;
            $drawPts = (float) $rules->draw_points;
            $lossPts = (float) $rules->loss_points;
            $noContestPts = (float) $rules->no_contest_points;
            $tieBreaker = $rules->tie_breaker_rule;

            $entriesQuery = Entry::where('derby_id', $derbyId)->where('status', 'ACTIVE');
            if ($categoryFilter) {
                $entriesQuery->where('category', $categoryFilter);
            }
            $entries = $entriesQuery->get();

            $confirmedResults = $this->resultModel
                ->where('derby_id', $derbyId)
                ->where('status', 'CONFIRMED')
                ->with([
                    'match.matchLeft.entryDetail',
                    'match.matchRight.entryDetail',
                ])
                ->get();

            $standings = [];

            foreach ($entries as $entry) {
                $entryId = (int) $entry->id;
                $fightsCount = 0;
                $wins = 0;
                $draws = 0;
                $losses = 0;
                $noContest = 0;
                $cancelled = 0;
                $carryOver = 0;
                $totalDuration = 0;

                foreach ($confirmedResults as $result) {
                    $match = $result->match;
                    if (! $match) {
                        continue;
                    }

                    $leftEntryId = $match->matchLeft?->entryDetail?->entry_id;
                    $rightEntryId = $match->matchRight?->entryDetail?->entry_id;

                    $isLeft = ($leftEntryId === $entryId);
                    $isRight = ($rightEntryId === $entryId);

                    if (! $isLeft && ! $isRight) {
                        continue; // Entry did not participate in this match
                    }

                    $fightsCount++;

                    if ($result->winning_position === 'DRAW') {
                        $draws++;
                    } elseif ($result->winning_position === 'NO_CONTEST') {
                        $noContest++;
                    } elseif ($result->winning_position === 'CANCELLED') {
                        $cancelled++;
                    } elseif ($result->winning_position === 'CARRY_OVER') {
                        $carryOver++;
                    } elseif ($result->winning_entry_id === $entryId) {
                        $wins++;
                        if ($result->fight_duration_seconds) {
                            $totalDuration += (int) $result->fight_duration_seconds;
                        }
                    } else {
                        $losses++;
                    }
                }

                $points = ($wins * $winPts) + ($draws * $drawPts) + ($losses * $lossPts) + ($noContest * $noContestPts);

                $standings[] = [
                    'entry_id' => $entryId,
                    'entry_name' => $entry->entry_name,
                    'owner' => $entry->owner,
                    'place' => $entry->place,
                    'category' => $entry->category,
                    'fights_count' => $fightsCount,
                    'wins' => $wins,
                    'draws' => $draws,
                    'losses' => $losses,
                    'no_contest' => $noContest,
                    'cancelled' => $cancelled,
                    'carry_over' => $carryOver,
                    'points' => round($points, 2),
                    'total_duration_seconds' => $totalDuration,
                    'is_tied' => false,
                    'rank' => 1,
                ];
            }

            // Sorting based on configured tie breaker
            usort($standings, function ($a, $b) use ($tieBreaker, $confirmedResults) {
                // Primary criteria: Points descending
                if ($b['points'] <=> $a['points']) {
                    return $b['points'] <=> $a['points'];
                }

                if ($tieBreaker === 'FASTEST_KILL') {
                    if ($b['wins'] <=> $a['wins']) {
                        return $b['wins'] <=> $a['wins'];
                    }
                    // Faster cumulative kill time ranks higher (smaller duration preferred)
                    if ($a['total_duration_seconds'] !== $b['total_duration_seconds']) {
                        return $a['total_duration_seconds'] <=> $b['total_duration_seconds'];
                    }

                    return $a['losses'] <=> $b['losses'];
                }

                if ($tieBreaker === 'HEAD_TO_HEAD') {
                    $headToHeadWinner = $this->findHeadToHeadWinner($a['entry_id'], $b['entry_id'], $confirmedResults);
                    if ($headToHeadWinner === $a['entry_id']) {
                        return -1;
                    }
                    if ($headToHeadWinner === $b['entry_id']) {
                        return 1;
                    }
                }

                // Default & Total Wins First: Wins desc, then Losses asc, then Fights count desc
                if ($b['wins'] <=> $a['wins']) {
                    return $b['wins'] <=> $a['wins'];
                }

                if ($a['losses'] <=> $b['losses']) {
                    return $a['losses'] <=> $b['losses'];
                }

                return $b['fights_count'] <=> $a['fights_count'];
            });

            // Compute Ranks (with Co-Champions / Shared Rank formatting)
            $currentRank = 1;
            $count = count($standings);

            for ($i = 0; $i < $count; $i++) {
                if ($i > 0) {
                    $prev = $standings[$i - 1];
                    $curr = $standings[$i];

                    $isSameScore = ($prev['points'] == $curr['points']
                        && $prev['wins'] == $curr['wins']
                        && $prev['losses'] == $curr['losses']
                        && ($tieBreaker !== 'FASTEST_KILL' || $prev['total_duration_seconds'] == $curr['total_duration_seconds']));

                    if ($isSameScore) {
                        $standings[$i]['rank'] = $standings[$i - 1]['rank'];
                        $standings[$i]['is_tied'] = true;
                        $standings[$i - 1]['is_tied'] = true;
                    } else {
                        $standings[$i]['rank'] = $i + 1;
                    }
                } else {
                    $standings[$i]['rank'] = 1;
                }
            }

            return $standings;
        });
    }

    /**
     * Determine head-to-head winner between two entries from confirmed results.
     */
    protected function findHeadToHeadWinner(int $entryAId, int $entryBId, $confirmedResults): ?int
    {
        foreach ($confirmedResults as $result) {
            $match = $result->match;
            if (! $match) {
                continue;
            }

            $leftId = $match->matchLeft?->entryDetail?->entry_id;
            $rightId = $match->matchRight?->entryDetail?->entry_id;

            $isMatchBetween = ($leftId === $entryAId && $rightId === $entryBId) ||
                              ($leftId === $entryBId && $rightId === $entryAId);

            if ($isMatchBetween && $result->winning_entry_id) {
                return (int) $result->winning_entry_id;
            }
        }

        return null;
    }

    /**
     * Get executive scoring dashboard summary metrics.
     */
    public function getScoringDashboardSummary(int $derbyId): array
    {
        return Cache::remember("derby_dashboard_summary_{$derbyId}", 300, function () use ($derbyId) {
            $derby = $this->derbyModel->with(['scoringRule'])->findOrFail($derbyId);
            $rules = $this->getOrCreateRules($derbyId);

            $totalMatches = $this->matchModel->where('derby_id', $derbyId)->count();
            $matchedMatches = $this->matchModel->where('derby_id', $derbyId)->where('status', 'MATCHED')->count();
            $totalEntries = Entry::where('derby_id', $derbyId)->where('status', 'ACTIVE')->count();

            $results = $this->resultModel->where('derby_id', $derbyId)->get();

            $confirmedCount = $results->where('status', 'CONFIRMED')->count();
            $pendingCount = $results->where('status', 'PENDING_CONFIRMATION')->count();
            $draftCount = $results->where('status', 'DRAFT')->count();
            $disputedCount = $results->where('status', 'DISPUTED')->count();
            $voidedCount = $results->where('status', 'VOIDED')->count();

            $recordedMatches = $results->pluck('match_id')->unique()->count();
            $unrecordedCount = max(0, $totalMatches - $recordedMatches);

            $latestConfirmed = $this->resultModel
                ->where('derby_id', $derbyId)
                ->where('status', 'CONFIRMED')
                ->with([
                    'winningEntry',
                    'match.matchLeft.entryDetail.entry',
                    'match.matchRight.entryDetail.entry',
                ])
                ->latest('confirmed_at')
                ->limit(5)
                ->get();

            return [
                'derby' => $derby,
                'rules' => $rules,
                'is_published' => (bool) $rules->is_published,
                'total_matches' => $totalMatches,
                'matched_matches' => $matchedMatches,
                'total_entries' => $totalEntries,
                'confirmed_results' => $confirmedCount,
                'pending_results' => $pendingCount,
                'draft_results' => $draftCount,
                'disputed_results' => $disputedCount,
                'voided_results' => $voidedCount,
                'unrecorded_matches' => $unrecordedCount,
                'completion_percentage' => $totalMatches > 0 ? round(($confirmedCount / $totalMatches) * 100, 1) : 0,
                'latest_confirmed' => $latestConfirmed,
            ];
        });
    }

    /**
     * Get detailed match-by-match fight history for an entry.
     */
    public function getEntryMatchHistory(int $entryId): array
    {
        $entry = Entry::with(['entryDetails'])->findOrFail($entryId);
        $entryDetailIds = $entry->entryDetails->pluck('id')->toArray();

        $matches = $this->matchModel
            ->whereHas('matchDetails', function ($q) use ($entryDetailIds) {
                $q->whereIn('entry_dtl_id', $entryDetailIds);
            })
            ->with([
                'result',
                'matchLeft.entryDetail.entry',
                'matchRight.entryDetail.entry',
                'scheduleDetails',
            ])
            ->orderBy('match_number')
            ->get();

        $history = [];

        foreach ($matches as $match) {
            $isLeft = in_array($match->matchLeft?->entry_dtl_id, $entryDetailIds);
            $mySide = $isLeft ? $match->matchLeft : $match->matchRight;
            $opponentSide = $isLeft ? $match->matchRight : $match->matchLeft;
            $result = $match->result;

            $status = $result?->status ?? 'UNRECORDED';
            $outcome = 'SCHEDULED';
            $pointsEarned = 0.0;

            if ($result && $result->isConfirmed()) {
                if ($result->winning_position === 'DRAW') {
                    $outcome = 'DRAW';
                    $pointsEarned = 0.5;
                } elseif ($result->winning_position === 'NO_CONTEST') {
                    $outcome = 'NO_CONTEST';
                } elseif ($result->winning_position === 'CANCELLED') {
                    $outcome = 'CANCELLED';
                } elseif ($result->winning_position === 'CARRY_OVER') {
                    $outcome = 'CARRY_OVER';
                    $pointsEarned = 0.0;
                } elseif ($result->winning_entry_id === $entryId) {
                    $outcome = 'WIN';
                    $pointsEarned = 1.0;
                } else {
                    $outcome = 'LOSS';
                }
            } elseif ($result) {
                $outcome = $result->winning_position;
            }

            $history[] = [
                'match_id' => $match->id,
                'match_number' => $match->match_number,
                'fight_number' => $match->scheduleDetails->first()?->fight_number,
                'my_rooster' => [
                    'wing_band' => $mySide?->entryDetail?->wing_band,
                    'weight' => $mySide?->entryDetail?->weight,
                    'category' => $mySide?->entryDetail?->category,
                ],
                'opponent' => [
                    'entry_name' => $opponentSide?->entryDetail?->entry?->entry_name ?? 'Vacant / Bye',
                    'owner' => $opponentSide?->entryDetail?->entry?->owner ?? '-',
                    'wing_band' => $opponentSide?->entryDetail?->wing_band ?? '-',
                    'weight' => $opponentSide?->entryDetail?->weight ?? '-',
                ],
                'result_status' => $status,
                'outcome' => $outcome,
                'points_earned' => $pointsEarned,
                'fight_duration_seconds' => $result?->fight_duration_seconds,
                'remarks' => $result?->remarks,
            ];
        }

        return $history;
    }

    /**
     * Get all derbies currently published to the public portal and arena.
     */
    public function getPublishedDerbies()
    {
        return Cache::remember('derby_published_list', 300, function () {
            return $this->derbyModel
                ->whereNotIn('status', ['CANCELLED', 'CLOSED'])
                ->whereHas('scoringRule', function ($q) {
                    $q->where('is_published', true);
                })
                ->with(['scoringRule'])
                ->orderBy('schedule', 'desc')
                ->get();
        });
    }

    /**
     * Fetch complete public-safe arena display payload for a published derby.
     */
    public function getPublicArenaData(int $derbyId): ?array
    {
        return Cache::remember("derby_arena_data_{$derbyId}", 300, function () use ($derbyId) {
            $derby = $this->derbyModel->with(['scoringRule'])->find($derbyId);
            if (! $derby || ! $derby->scoringRule || ! $derby->scoringRule->is_published) {
                return null;
            }

            $rules = $derby->scoringRule;
            $standings = $this->calculateStandings($derbyId);

            $schedule = Schedule::where('derby_id', $derbyId)
                ->whereNotIn('status', ['CANCELLED'])
                ->latest()
                ->first();

            $currentFight = null;
            $nextFight = null;
            $arenaState = \App\Models\Arena\DerbyArenaState::where('derby_id', $derbyId)
                ->with(['activeJumpOff'])
                ->first();

            $fightsList = [];
            if ($schedule) {
                $fights = ScheduleDetail::where('schedule_id', $schedule->id)
                    ->whereNotNull('match_id')
                    ->with([
                        'match.matchLeft.entryDetail.entry',
                        'match.matchRight.entryDetail.entry',
                        'match.result',
                    ])
                    ->orderBy('fight_number')
                    ->get();

                if ($arenaState && $arenaState->active_schedule_detail_id) {
                    $currentFight = $fights->firstWhere('id', $arenaState->active_schedule_detail_id);
                    if ($arenaState->isJumpOffActive()) {
                        // In jump-off mode, the on-deck/next fight is the held paused fight
                        $nextFight = $arenaState->paused_schedule_detail_id
                            ? $fights->firstWhere('id', $arenaState->paused_schedule_detail_id)
                            : null;
                    } elseif ($currentFight) {
                        $currentIndex = $fights->search(fn ($f) => $f->id === $currentFight->id);
                        $nextFight = ($currentIndex !== false) ? $fights->get($currentIndex + 1) : null;
                    }
                }

                if (! $currentFight) {
                    $unconfirmedIndex = $fights->search(function ($f) {
                        return ! $f->match?->result || ! $f->match->result->isConfirmed();
                    });

                    if ($unconfirmedIndex !== false) {
                        $currentFight = $fights->get($unconfirmedIndex);
                        $nextFight = $fights->get($unconfirmedIndex + 1);
                    } else {
                        $currentFight = $fights->last();
                    }
                }

                $fightsList = $fights->map(fn ($f) => $this->formatPublicFight($f))->values()->all();
            }

            $latestConfirmed = $this->resultModel
                ->where('derby_id', $derbyId)
                ->where('status', 'CONFIRMED')
                ->with([
                    'winningEntry',
                    'match.matchLeft.entryDetail.entry',
                    'match.matchRight.entryDetail.entry',
                ])
                ->latest('confirmed_at')
                ->limit(5)
                ->get();

            return [
                'derby' => [
                    'id' => $derby->id,
                    'title' => $derby->title,
                    'reference' => $derby->reference,
                    'description' => $derby->description,
                    'schedule' => $derby->schedule,
                    'status' => $derby->status,
                ],
                'rules' => [
                    'win_points' => (float) $rules->win_points,
                    'draw_points' => (float) $rules->draw_points,
                    'loss_points' => (float) $rules->loss_points,
                    'no_contest_points' => (float) $rules->no_contest_points,
                    'tie_breaker_rule' => $rules->tie_breaker_rule,
                ],
                'current_fight' => $currentFight ? $this->formatPublicFight($currentFight) : null,
                'next_fight' => $nextFight ? $this->formatPublicFight($nextFight) : null,
                'arena_state' => [
                    'operational_status' => $arenaState?->operational_status ?? 'SEQUENTIAL_ACTIVE',
                    'is_jump_off'        => $arenaState?->isJumpOffActive() ?? false,
                    'is_paused'          => $arenaState?->isPaused() ?? false,
                    'is_ready_to_resume' => $arenaState?->isReadyToResume() ?? false,
                    'pause_reason'       => $arenaState?->pause_reason,
                    'paused_fight'       => ($arenaState?->paused_schedule_detail_id && $fights->firstWhere('id', $arenaState->paused_schedule_detail_id))
                        ? $this->formatPublicFight($fights->firstWhere('id', $arenaState->paused_schedule_detail_id))
                        : null,
                    'active_jump_off_id' => $arenaState?->active_jump_off_id,
                    'jump_off_reason'    => $arenaState?->activeJumpOff?->jump_off_reason,
                ],
                'fights' => $fightsList,
                'standings' => $standings,
                'latest_results' => $latestConfirmed->map(function ($res) {
                    return [
                        'match_number' => $res->match?->match_number,
                        'winning_position' => $res->winning_position,
                        'winner_name' => $res->winningEntry?->entry_name,
                        'left_entry' => $res->match?->matchLeft?->entryDetail?->entry?->entry_name,
                        'right_entry' => $res->match?->matchRight?->entryDetail?->entry?->entry_name,
                        'fight_duration_seconds' => $res->fight_duration_seconds,
                        'confirmed_at' => $res->confirmed_at?->format('h:i A'),
                    ];
                })->toArray(),
            ];
        });
    }

    /**
     * Format a schedule detail fight for public arena presentation.
     */
    protected function formatPublicFight(ScheduleDetail $fight): array
    {
        $match = $fight->match;
        $left = $match?->matchLeft?->entryDetail;
        $right = $match?->matchRight?->entryDetail;
        $res = $match?->result;

        return [
            'schedule_detail_id' => $fight->id,
            'fight_number' => $fight->fight_number,
            'match_number' => $match?->match_number,
            'start_time' => $fight->start_time,
            'category' => $left?->category ?: ($right?->category ?: 'COCK'),
            'left' => [
                'entry_name' => $left?->entry?->entry_name ?? 'Vacant / Bye',
                'owner' => $left?->entry?->owner ?? '-',
                'weight' => $left?->weight ?? '-',
                'wing_band' => $left?->wing_band ?? '-',
                'leg_band' => $left?->leg_band ?? '-',
            ],
            'right' => [
                'entry_name' => $right?->entry?->entry_name ?? 'Vacant / Bye',
                'owner' => $right?->entry?->owner ?? '-',
                'weight' => $right?->weight ?? '-',
                'wing_band' => $right?->wing_band ?? '-',
                'leg_band' => $right?->leg_band ?? '-',
            ],
            'result' => $res && $res->isConfirmed() ? [
                'winning_position' => $res->winning_position,
                'duration_seconds' => $res->fight_duration_seconds,
            ] : null,
        ];
    }

    /**
     * Assert that the derby is not locked or closed.
     */
    protected function assertDerbyNotLocked(int $derbyId): void
    {
        $derby = $this->derbyModel->with(['scoringRule'])->findOrFail($derbyId);
        if ($derby->status === 'CLOSED' || ($derby->scoringRule && $derby->scoringRule->is_locked)) {
            throw new InvalidArgumentException('This derby has been officially finalized and locked. No further result modifications are permitted.');
        }
    }

    /**
     * Officially finalize and lock a derby.
     *
     * Validates that all matched fights are confirmed and no open disputes exist.
     * Sets derbies.status = 'CLOSED' and derby_scoring_rules.is_locked = true.
     */
    public function finalizeDerby(int $derbyId, ?int $userId = null): Derby
    {
        $finalizedDerby = DB::transaction(function () use ($derbyId, $userId) {
            $derby = $this->derbyModel->lockForUpdate()->findOrFail($derbyId);
            $rules = $this->getOrCreateRules($derbyId);

            if ($derby->status === 'CLOSED' && $rules->is_locked) {
                throw new InvalidArgumentException('Derby is already finalized and locked.');
            }

            // Check total matches
            $totalMatches = $this->matchModel->where('derby_id', $derbyId)->where('status', 'MATCHED')->count();
            if ($totalMatches === 0) {
                throw new InvalidArgumentException('Cannot finalize derby: No matched fights exist for this derby.');
            }

            // Check results
            $results = $this->resultModel->where('derby_id', $derbyId)->get();
            $confirmedCount = $results->where('status', 'CONFIRMED')->count();
            $disputedCount = $results->where('status', 'DISPUTED')->count();
            $pendingCount = $results->whereIn('status', ['DRAFT', 'PENDING_CONFIRMATION'])->count();

            if ($disputedCount > 0) {
                throw new InvalidArgumentException("Cannot finalize derby: There are {$disputedCount} disputed results that must be resolved.");
            }

            if ($pendingCount > 0) {
                throw new InvalidArgumentException("Cannot finalize derby: There are {$pendingCount} results pending confirmation.");
            }

            if ($confirmedCount < $totalMatches) {
                $unrecorded = $totalMatches - $confirmedCount;
                throw new InvalidArgumentException("Cannot finalize derby: {$unrecorded} matches do not have confirmed results.");
            }

            // Perform finalization
            $derby->update([
                'status' => 'CLOSED',
            ]);

            $rules->update([
                'is_locked' => true,
            ]);

            // Log finalization audit entry
            $this->resultLogModel->create([
                'result_id' => $results->first()?->id ?? 0,
                'match_id' => $results->first()?->match_id ?? 0,
                'user_id' => $userId,
                'action' => 'DERBY_FINALIZED',
                'old_values' => ['derby_status' => 'OPEN', 'is_locked' => false],
                'new_values' => ['derby_status' => 'CLOSED', 'is_locked' => true],
                'reason' => 'Official derby tournament finalization and championship certification.',
                'ip_address' => request()?->ip(),
            ]);

            return $derby->fresh(['scoringRule']);
        });

        $this->broadcastUpdate($derbyId, 'FINALIZED');

        return $finalizedDerby;
    }

    /**
     * Prepare complete data payload for Derby Standings PDF report.
     */
    public function getStandingsPdfData(int $derbyId): array
    {
        $derby = $this->derbyModel->with(['scoringRule'])->findOrFail($derbyId);
        $rules = $this->getOrCreateRules($derbyId);
        $standings = $this->calculateStandings($derbyId);

        $totalFights = $this->matchModel->where('derby_id', $derbyId)->count();
        $confirmedFights = $this->resultModel->where('derby_id', $derbyId)->where('status', 'CONFIRMED')->count();

        // Determine champion(s)
        $champions = collect($standings)->filter(fn ($s) => $s['rank'] === 1)->values()->all();

        return [
            'derby' => [
                'id' => $derby->id,
                'title' => $derby->title,
                'reference' => $derby->reference,
                'description' => $derby->description,
                'schedule' => $derby->schedule ? \Carbon\Carbon::parse($derby->schedule)->format('F d, Y') : 'N/A',
                'status' => $derby->status,
                'is_locked' => (bool) $rules->is_locked,
            ],
            'rules' => [
                'win_points' => (float) $rules->win_points,
                'draw_points' => (float) $rules->draw_points,
                'loss_points' => (float) $rules->loss_points,
                'no_contest_points' => (float) $rules->no_contest_points,
                'tie_breaker_rule' => $rules->tie_breaker_rule,
            ],
            'total_entries' => count($standings),
            'total_fights' => $totalFights,
            'confirmed_fights' => $confirmedFights,
            'standings' => $standings,
            'champions' => $champions,
            'generated_at' => now()->format('F d, Y h:i A'),
        ];
    }

    /**
     * Prepare complete data payload for Derby Match Results PDF report.
     */
    public function getMatchResultsPdfData(int $derbyId): array
    {
        $derby = $this->derbyModel->with(['scoringRule'])->findOrFail($derbyId);
        $rules = $this->getOrCreateRules($derbyId);

        $schedule = Schedule::where('derby_id', $derbyId)->whereNotIn('status', ['CANCELLED'])->latest()->first();

        $fights = [];
        if ($schedule) {
            $scheduleDetails = ScheduleDetail::where('schedule_id', $schedule->id)
                ->whereNotNull('match_id')
                ->with([
                    'match.matchLeft.entryDetail.entry',
                    'match.matchRight.entryDetail.entry',
                    'match.result.confirmedBy',
                    'match.result.winningEntry',
                ])
                ->orderBy('fight_number')
                ->get();

            foreach ($scheduleDetails as $sd) {
                $match = $sd->match;
                $left = $match?->matchLeft?->entryDetail;
                $right = $match?->matchRight?->entryDetail;
                $res = $match?->result;

                $durationFormatted = '-';
                if ($res && $res->fight_duration_seconds !== null) {
                    $mins = floor($res->fight_duration_seconds / 60);
                    $secs = $res->fight_duration_seconds % 60;
                    $durationFormatted = sprintf('%02d:%02d', $mins, $secs) . " ({$res->fight_duration_seconds}s)";
                }

                $fights[] = [
                    'fight_number' => $sd->fight_number,
                    'match_number' => $match?->match_number,
                    'start_time' => $sd->start_time ? \Carbon\Carbon::parse($sd->start_time)->format('h:i A') : '-',
                    'category' => $left?->category ?: ($right?->category ?: 'COCK'),
                    'left' => [
                        'entry_name' => $left?->entry?->entry_name ?? 'Vacant / Bye',
                        'owner' => $left?->entry?->owner ?? '-',
                        'wing_band' => $left?->wing_band ?? '-',
                        'weight' => $left?->weight ?? '-',
                    ],
                    'right' => [
                        'entry_name' => $right?->entry?->entry_name ?? 'Vacant / Bye',
                        'owner' => $right?->entry?->owner ?? '-',
                        'wing_band' => $right?->wing_band ?? '-',
                        'weight' => $right?->weight ?? '-',
                    ],
                    'winning_position' => $res?->winning_position ?? 'UNRECORDED',
                    'winner_name' => $res?->winningEntry?->entry_name ?? ($res?->winning_position === 'DRAW' ? 'DRAW (TABLA)' : ($res?->winning_position === 'CARRY_OVER' ? 'CARRY OVER' : '-')),
                    'status' => $res?->status ?? 'UNRECORDED',
                    'duration' => $durationFormatted,
                    'confirmed_by' => $res?->confirmedBy?->name ?? '-',
                    'confirmed_at' => $res?->confirmed_at ? \Carbon\Carbon::parse($res->confirmed_at)->format('h:i A') : '-',
                ];
            }
        }

        return [
            'derby' => [
                'id' => $derby->id,
                'title' => $derby->title,
                'reference' => $derby->reference,
                'description' => $derby->description,
                'schedule' => $derby->schedule ? \Carbon\Carbon::parse($derby->schedule)->format('F d, Y') : 'N/A',
                'status' => $derby->status,
                'is_locked' => (bool) $rules->is_locked,
            ],
            'fights' => $fights,
            'total_fights' => count($fights),
            'confirmed_fights' => collect($fights)->where('status', 'CONFIRMED')->count(),
            'generated_at' => now()->format('F d, Y h:i A'),
        ];
    }

    /**
     * Clear all cached scoring queries for the given derby.
     */
    public function clearDerbyScoringCache(int $derbyId): void
    {
        Cache::forget("derby_arena_data_{$derbyId}");
        Cache::forget("derby_dashboard_summary_{$derbyId}");
        Cache::forget('derby_published_list');
        Cache::forget("derby_standings_{$derbyId}_all");

        $defaultCategories = ['COCK', 'STAG', 'STAG 1', 'STAG 2', 'BULLSTAG'];
        foreach ($defaultCategories as $cat) {
            Cache::forget("derby_standings_{$derbyId}_{$cat}");
        }

        try {
            $dbCategories = Entry::where('derby_id', $derbyId)
                ->whereNotNull('category')
                ->distinct()
                ->pluck('category')
                ->toArray();
            foreach ($dbCategories as $cat) {
                Cache::forget("derby_standings_{$derbyId}_{$cat}");
            }
        } catch (\Throwable) {
            // Failsafe in case DB connection or model is unavailable during testing
        }
    }

    /**
     * Broadcast live update event via Reverb WebSockets.
     * Failsafe: logs warnings on broadcast transport issues without interrupting the DB transaction.
     */
    public function broadcastUpdate(int $derbyId, string $action = 'UPDATED', ?int $resultId = null): void
    {
        $this->clearDerbyScoringCache($derbyId);

        try {
            DerbyScoringUpdated::dispatch($derbyId, $action, $resultId);
        } catch (\Throwable $e) {
            logger()->warning('Derby real-time Reverb broadcast skipped: '.$e->getMessage(), [
                'derby_id' => $derbyId,
                'action' => $action,
            ]);
        }
    }
}
