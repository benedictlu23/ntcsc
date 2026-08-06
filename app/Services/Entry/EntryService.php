<?php

namespace App\Services\Entry;

use Illuminate\Support\Facades\DB;
use App\Models\DerbyEntry\Entry;


class EntryService
{

    protected $entryModel;

    public function __construct(Entry $entryModel)
    {
        $this->entryModel = $entryModel;
    }


    public function createEntry(array $data): Entry
    {
        return DB::transaction(function () use ($data) {
            $payload = [
                'derby_id' => $data['derby_id'],
                'entry_name' => $data['entry_name'],
                'owner' => $data['owner'],
                'place' => $data['place'],
                'created_by' => $data['created_by'],
                'status' =>  'ACTIVE',
            ];
            $entry =  $this->entryModel->create($payload);
            if ($data['entry_details']) {
                $entry->entryDetails()->createMany($data['entry_details']);
            }

            return $entry;
        });
    }
}
