<?php

namespace App\Services\Entry;

use Illuminate\Support\Facades\DB;
use App\Models\DerbyEntry\Entry;


use App\Models\DerbyEntry\AdjustmentLog;
use App\Models\DerbyEntry\EntryDetail;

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
                'category' => $data['category'] ?? null,
                'created_by' => $data['created_by'],
                'status' =>  'ACTIVE',
            ];
            $entry =  $this->entryModel->create($payload);
            if (!empty($data['entry_details'])) {
                $details = array_map(function ($dtl) {
                    return [
                        'weight' => $dtl['weight'] ?? null,
                        'wing_band' => $dtl['wing_band'] ?? null,
                        'category' => !empty($dtl['category']) ? $dtl['category'] : 'COCK',
                    ];
                }, $data['entry_details']);
                $entry->entryDetails()->createMany($details);
            }

            return $entry;
        });
    }

    public function updateEntry(int|Entry $entry, array $data, int $userId, ?string $ipAddress = null): Entry
    {
        return DB::transaction(function () use ($entry, $data, $userId, $ipAddress) {
            $entryInstance = ($entry instanceof Entry) ? $entry : $this->entryModel->findOrFail($entry);
            $entryInstance->load('entryDetails');

            $oldDetails = $entryInstance->entryDetails->values();
            $oldSnapshot = [
                'entry_name' => $entryInstance->entry_name,
                'owner' => $entryInstance->owner,
                'place' => $entryInstance->place,
                'category' => $entryInstance->category,
                'entry_details' => $oldDetails->map(function ($d, $idx) {
                    return [
                        'id' => $d->id,
                        'entry_no' => $idx + 1,
                        'weight' => $d->weight,
                        'wing_band' => $d->wing_band,
                        'category' => $d->category,
                    ];
                })->toArray(),
            ];

            $changesList = [];
            $modifiedFields = [];

            // Check entry header fields
            if (isset($data['entry_name']) && $data['entry_name'] !== $entryInstance->entry_name) {
                $changesList[] = sprintf('Entry Name changed from "%s" to "%s"', $entryInstance->entry_name, $data['entry_name']);
                $modifiedFields[] = 'entry_name';
                $entryInstance->entry_name = $data['entry_name'];
            }

            if (isset($data['owner']) && $data['owner'] !== $entryInstance->owner) {
                $changesList[] = sprintf('Owner changed from "%s" to "%s"', $entryInstance->owner, $data['owner']);
                $modifiedFields[] = 'owner';
                $entryInstance->owner = $data['owner'];
            }

            if (array_key_exists('place', $data) && $data['place'] !== $entryInstance->place) {
                $changesList[] = sprintf('Place changed from "%s" to "%s"', $entryInstance->place ?? '', $data['place'] ?? '');
                $modifiedFields[] = 'place';
                $entryInstance->place = $data['place'];
            }

            if (array_key_exists('category', $data) && $data['category'] !== $entryInstance->category) {
                $changesList[] = sprintf('Category changed from "%s" to "%s"', $entryInstance->category ?? '', $data['category'] ?? '');
                $modifiedFields[] = 'category';
                $entryInstance->category = $data['category'];
            }

            $entryInstance->save();

            // Check entry details (per rooster)
            $newDetailsSnapshot = [];
            if (isset($data['entry_details']) && is_array($data['entry_details'])) {
                foreach ($data['entry_details'] as $index => $detailInput) {
                    $roosterNo = $index + 1;
                    $detailModel = null;

                    if (!empty($detailInput['id'])) {
                        $detailModel = EntryDetail::find($detailInput['id']);
                    } elseif (isset($oldDetails[$index])) {
                        $detailModel = $oldDetails[$index];
                    }

                    $newWeight = isset($detailInput['weight']) ? (string)$detailInput['weight'] : '';
                    $newWingBand = isset($detailInput['wing_band']) ? (string)$detailInput['wing_band'] : '';
                    $newCategory = isset($detailInput['category']) ? (string)$detailInput['category'] : '';

                    if ($detailModel) {
                        $oldWeight = (string)($detailModel->weight ?? '');
                        $oldWingBand = (string)($detailModel->wing_band ?? '');
                        $oldCategory = (string)($detailModel->category ?? '');

                        if ($newWeight !== $oldWeight) {
                            $changesList[] = sprintf('Rooster #%d Weight changed from "%s" to "%s"', $roosterNo, $oldWeight, $newWeight);
                            $modifiedFields[] = "rooster_{$roosterNo}_weight";
                        }

                        if ($newWingBand !== $oldWingBand) {
                            $changesList[] = sprintf('Rooster #%d Wing Band changed from "%s" to "%s"', $roosterNo, $oldWingBand, $newWingBand);
                            $modifiedFields[] = "rooster_{$roosterNo}_wing_band";
                        }

                        if ($newCategory !== '' && $newCategory !== $oldCategory) {
                            $changesList[] = sprintf('Rooster #%d Category changed from "%s" to "%s"', $roosterNo, $oldCategory ?: 'None', $newCategory);
                            $modifiedFields[] = "rooster_{$roosterNo}_category";
                        }

                        $effectiveCategory = $newCategory !== '' ? $newCategory : ($oldCategory ?: 'COCK');

                        $detailModel->update([
                            'weight' => $newWeight,
                            'wing_band' => $newWingBand,
                            'category' => $effectiveCategory,
                        ]);

                        $newDetailsSnapshot[] = [
                            'id' => $detailModel->id,
                            'entry_no' => $roosterNo,
                            'weight' => $newWeight,
                            'wing_band' => $newWingBand,
                            'category' => $effectiveCategory,
                        ];
                    } else {
                        $effectiveCategory = $newCategory !== '' ? $newCategory : 'COCK';
                        $newDetail = $entryInstance->entryDetails()->create([
                            'weight' => $newWeight,
                            'wing_band' => $newWingBand,
                            'category' => $effectiveCategory,
                        ]);
                        $changesList[] = sprintf('Added Rooster #%d (Weight: "%s", Wing Band: "%s", Category: "%s")', $roosterNo, $newWeight, $newWingBand, $effectiveCategory);
                        $modifiedFields[] = "rooster_{$roosterNo}";

                        $newDetailsSnapshot[] = [
                            'id' => $newDetail->id,
                            'entry_no' => $roosterNo,
                            'weight' => $newWeight,
                            'wing_band' => $newWingBand,
                            'category' => $effectiveCategory,
                        ];
                    }
                }
            }

            $newSnapshot = [
                'entry_name' => $entryInstance->entry_name,
                'owner' => $entryInstance->owner,
                'place' => $entryInstance->place,
                'category' => $entryInstance->category,
                'entry_details' => $newDetailsSnapshot,
            ];

            // Always create an adjustment log if changes occurred (or record adjustment event)
            if (!empty($changesList)) {
                AdjustmentLog::create([
                    'entry_id' => $entryInstance->id,
                    'derby_id' => $entryInstance->derby_id,
                    'user_id' => $userId,
                    'action' => 'ENTRY_ADJUSTMENT',
                    'field_name' => implode(', ', array_unique($modifiedFields)),
                    'old_values' => $oldSnapshot,
                    'new_values' => $newSnapshot,
                    'description' => implode("\n", $changesList),
                    'ip_address' => $ipAddress,
                ]);
            }

            return $entryInstance->fresh(['entryDetails', 'adjustmentLogs']);
        });
    }
}
