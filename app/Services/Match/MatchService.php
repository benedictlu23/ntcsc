<?php

namespace App\Services\Match;

use Illuminate\Support\Facades\DB;
use App\Models\DerbyMatchUp\MatchUp;
use App\Models\DerbyMatchUp\MatchDetail;
use App\Models\DerbyEntry\EntryDetail;
use App\Models\DerbyEntry\Entry;

class MatchService
{

    protected $match;
    protected $matchDetail;

    public function __construct(MatchUp $match, MatchDetail $matchDetail)
    {
        $this->match = $match;
        $this->matchDetail = $matchDetail;
    }

    public function addToLeft(array $data): MatchUp
    {
        return DB::transaction(function () use ($data) {
            $incomingDetail = EntryDetail::with('entry')->findOrFail($data['entry_dtl_id']);

            // 1. Find an UNMATCHED fight that specifically lacks a LEFT side entry
            $match = $this->match
                ->where('derby_id', $data['derby_id'])
                ->where('status', 'UNMATCHED')
                ->whereDoesntHave('matchDetails', function ($query) {
                    $query->where('position', 'LEFT');
                })
                ->lockForUpdate() // Prevent race conditions
                ->first();

            // If an unmatched fight exists with an opponent on RIGHT, validate the pairing
            if ($match) {
                $rightSide = $match->matchDetails()->where('position', 'RIGHT')->with('entryDetail.entry')->first();
                if ($rightSide && $rightSide->entryDetail) {
                    $this->validateMatchPairing($incomingDetail, $rightSide->entryDetail, (int) $data['derby_id']);
                }
            }

            // 2. If no available unmatched slot exists, create a new fight record
            if (! $match) {
                $match = $this->match->create([
                    'match_number' => $this->getMatchNumber($data['derby_id']) + 1,
                    'derby_id'     => $data['derby_id'],
                    'remarks'      => $data['remarks'] ?? null,
                    'status'       => 'UNMATCHED',
                ]);
            }

            // 3. Attach the LEFT entry
            $match->matchDetails()->create([
                'position'     => 'LEFT',
                'entry_dtl_id' => $data['entry_dtl_id'],
            ]);

            // 4. Update status to MATCHED ONLY if both sides (LEFT and RIGHT) now exist
            if ($match->matchDetails()->count() >= 2) {
                $match->update(['status' => 'MATCHED']);
            }

            return $match;
        });
    }

    public function addToRight(array $data): MatchUp
    {
        return DB::transaction(function () use ($data) {
            $incomingDetail = EntryDetail::with('entry')->findOrFail($data['entry_dtl_id']);

            // 1. Find an UNMATCHED fight that specifically lacks a RIGHT side entry
            $match = $this->match
                ->where('derby_id', $data['derby_id'])
                ->where('status', 'UNMATCHED')
                ->whereDoesntHave('matchDetails', function ($query) {
                    $query->where('position', 'RIGHT');
                })
                ->lockForUpdate() // Prevent race conditions
                ->first();

            // If an unmatched fight exists with an opponent on LEFT, validate the pairing
            if ($match) {
                $leftSide = $match->matchDetails()->where('position', 'LEFT')->with('entryDetail.entry')->first();
                if ($leftSide && $leftSide->entryDetail) {
                    $this->validateMatchPairing($incomingDetail, $leftSide->entryDetail, (int) $data['derby_id']);
                }
            }

            // 2. If no available unmatched slot exists, create a new fight record
            if (! $match) {
                $match = $this->match->create([
                    'match_number' => $this->getMatchNumber($data['derby_id']) + 1,
                    'derby_id'     => $data['derby_id'],
                    'remarks'      => $data['remarks'] ?? null,
                    'status'       => 'UNMATCHED',
                ]);
            }

            // 3. Attach the RIGHT entry
            $match->matchDetails()->create([
                'position'     => 'RIGHT',
                'entry_dtl_id' => $data['entry_dtl_id'],
            ]);

            // 4. Update status to MATCHED ONLY if both sides (LEFT and RIGHT) now exist
            if ($match->matchDetails()->count() >= 2) {
                $match->update(['status' => 'MATCHED']);
            }

            return $match;
        });
    }

    /**
     * Validate match-up rules:
     * 1. Self-Match: Block matching against same entry or owner
     * 2. Duplicate Match: Block duplicate opponent in same derby
     * 3. Category Lock: Block cross-category matches, EXCEPT allow Stag 1 vs Stag 2
     */
    public function validateMatchPairing(EntryDetail $incomingDetail, EntryDetail $opponentDetail, int $derbyId): void
    {
        $incomingEntry = $incomingDetail->entry;
        $opponentEntry = $opponentDetail->entry;

        if (!$incomingEntry || !$opponentEntry) {
            throw new \Exception("Invalid entry details for match validation.");
        }

        // 1. Self-Match: Block matching an entry against the same entry name/owner
        $sameId = ($incomingEntry->id === $opponentEntry->id);
        $sameName = (trim(strtolower($incomingEntry->entry_name)) === trim(strtolower($opponentEntry->entry_name)));
        $sameOwner = (!empty($incomingEntry->owner) && trim(strtolower($incomingEntry->owner)) === trim(strtolower($opponentEntry->owner)));

        if ($sameId || $sameName || $sameOwner) {
            throw new \Exception("Self-match blocked: Cannot pair against the same entry or owner ('{$incomingEntry->entry_name}' / '{$incomingEntry->owner}').");
        }

        // 2. Duplicate Match: Block duplicate opponent in this derby
        $existingMatchAgainstSameOpponent = $this->match
            ->where('derby_id', $derbyId)
            ->where('status', '!=', 'CANCELLED')
            ->whereHas('matchDetails', function ($query) use ($incomingEntry) {
                $query->whereHas('entryDetail', function ($q) use ($incomingEntry) {
                    $q->where('entry_id', $incomingEntry->id);
                });
            })
            ->whereHas('matchDetails', function ($query) use ($opponentEntry) {
                $query->whereHas('entryDetail', function ($q) use ($opponentEntry) {
                    $q->where('entry_id', $opponentEntry->id);
                });
            })
            ->exists();

        if ($existingMatchAgainstSameOpponent) {
            throw new \Exception("Duplicate match blocked: '{$incomingEntry->entry_name}' has already been matched against '{$opponentEntry->entry_name}' in this derby.");
        }

        // 3. Category Lock: Block cross-category matches, EXCEPT allow Stag 1 vs Stag 2
        $cat1 = strtoupper(trim($incomingDetail->category ?: ($incomingEntry->category ?: 'COCK')));
        $cat2 = strtoupper(trim($opponentDetail->category ?: ($opponentEntry->category ?: 'COCK')));

        $isSame = ($cat1 === $cat2);
        $isStag1VsStag2 = (
            ($cat1 === 'STAG 1' && $cat2 === 'STAG 2') ||
            ($cat1 === 'STAG 2' && $cat2 === 'STAG 1') ||
            ($cat1 === 'STAG' && in_array($cat2, ['STAG 1', 'STAG 2'])) ||
            ($cat2 === 'STAG' && in_array($cat1, ['STAG 1', 'STAG 2']))
        );

        if (!$isSame && !$isStag1VsStag2) {
            throw new \Exception("Category Lock blocked: Cross-category match between {$cat1} and {$cat2} is not allowed. Only identical categories or Stag 1 vs Stag 2 are permitted.");
        }
    }

    public static function getMatchNumber(int $derby_id): int
    {
        // Use MAX() on the column instead of count to avoid duplicate fight numbers when matches are deleted
        return (int) MatchUp::where('derby_id', $derby_id)->max('match_number');
    }

    public function backToLineup(int $match_id)
    {
        return DB::transaction(function () use ($match_id) {
            // 1. Find the match
            $match = $this->match->findOrFail($match_id);

            $derbyId = $match->derby_id;
            $deletedMatchNo = $match->match_number;

            // 2. Delete the match
            $match->delete();

            // 3. Update the sequence for the remaining matches in this derby
            // We use a raw update because it's faster than looping in PHP
            DB::update("
                UPDATE matches 
                SET match_number = match_number - 1 
                WHERE derby_id = ? 
                AND match_number > ?
            ", [$derbyId, $deletedMatchNo]);

            return $match;
        });
    }

    public function swapPosition(int $match_id)
    {
        return DB::transaction(function () use ($match_id) {
            // 1. Find the match and eager load the entries
            $match = $this->match->with(['matchLeft', 'matchRight'])->findOrFail($match_id);

            $leftEntry = $match->matchLeft;
            $rightEntry = $match->matchRight;

            // dd($leftEntry);

            // Safety check: ensure both entries exist
            if (!$leftEntry || !$rightEntry) {
                throw new \Exception("Missing entries for match {$match_id}");
            }

            // 2. Perform the swap
            // We must update them sequentially or use the original values carefully
            $leftEntry->update(['position' => 'RIGHT']);
            $rightEntry->update(['position' => 'LEFT']);

            return $match;
        });
    }
}
