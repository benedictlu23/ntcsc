<?php

namespace App\Services\Derby;

use Illuminate\Support\Facades\DB;
use App\Models\Derby\Derby;


class DerbyService
{

    protected $derbyModel;

    public function __construct(Derby $derbyModel)
    {
        $this->derbyModel = $derbyModel;
    }
    public function getDerbySummary()
    {
        return $this->derbyModel->select('id', 'reference', 'title', 'description', 'schedule', 'type_id', 'status', 'max_entry', 'created_by')->get();
    }

    public function createDerby(array $data): Derby
    {
        return DB::transaction(function () use ($data) {
            $currentYear = now()->year;
            $yearlyCount = $this->derbyModel
                ->whereYear('created_at', $currentYear)
                ->count() + 1;

            $reference = 'DBY-' . now()->format('my') . '-' . str_pad((string) $yearlyCount, 2, '0', STR_PAD_LEFT);

            $payload = [
                'reference' => $reference,
                'title' => $data['title'],
                'description' => $data['description'],
                'schedule' => $data['schedule'],
                'type_id' => $data['type_id'],
                'status' =>  'OPEN',
                'max_entry' => $data['max_entry'],
                'created_by' => $data['created_by'],
            ];
            $derby =  $this->derbyModel->create($payload);
            return $derby;
        });
    }

    public function closeDerby(int $derbyId): Derby
    {
        return DB::transaction(function () use ($derbyId) {
            $derby = $this->derbyModel->findOrFail($derbyId);
            $derby->update([
                'status' => 'CLOSED',
            ]);
            return $derby;
        });
    }
}
