<?php

namespace App\Services\Match;

use Illuminate\Support\Facades\DB;
use App\Models\DerbyMatchUp\MatchUp;
use App\Models\DerbyMatchUp\MatchDetail;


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
            // 1. Find an UNMATCHED fight that specifically lacks a RIGHT side entry
            $match = $this->match
                ->where('derby_id', $data['derby_id'])
                ->where('status', 'UNMATCHED')
                ->whereDoesntHave('matchDetails', function ($query) {
                    $query->where('position', 'LEFT');
                })
                ->lockForUpdate() // Prevent race conditions
                ->first();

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
            // 1. Find an UNMATCHED fight that specifically lacks a RIGHT side entry
            $match = $this->match
                ->where('derby_id', $data['derby_id'])
                ->where('status', 'UNMATCHED')
                ->whereDoesntHave('matchDetails', function ($query) {
                    $query->where('position', 'RIGHT');
                })
                ->lockForUpdate() // Prevent race conditions
                ->first();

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
