<?php

namespace App\Services\Schedule;

use Illuminate\Support\Facades\DB;
use App\Models\DerbyMatchUp\MatchUp;
use App\Models\DerbyMatchUp\MatchDetail;
use App\Models\Derby\Derby;
use App\Models\DerbySchedule\Schedule;
use App\Models\DerbySchedule\ScheduleDetail;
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

            // Optional: Handle case where record doesn't exist
            if (!$schedDetail) {
                throw new \Exception("Schedule detail not found for the given IDs.");
            }

            // 2. Update the model
            $schedDetail->update([
                'match_id' => $data['match_id'],
            ]);

            // 3. Return the model instance to satisfy the return type
            return $schedDetail;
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
}
