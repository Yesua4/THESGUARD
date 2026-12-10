<?php

namespace Tests;

use App\Models\DefenseSchedule;
use App\Models\Group;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    // A defense can only be scheduled for a group recommended for it. Tests
    // about other scheduling rules recommend the group first, as a user would.
    protected function postSchedule(array $payload)
    {
        $this->recommendFor($payload['group_id'] ?? null, $payload['defense_type'] ?? null);
        return $this->postJson('/api/schedules', $payload);
    }

    protected function putSchedule($id, array $payload)
    {
        $existing = DefenseSchedule::find($id);
        $this->recommendFor($payload['group_id'] ?? $existing?->group_id,
            array_key_exists('defense_type', $payload) ? $payload['defense_type'] : $existing?->defense_type);
        return $this->putJson("/api/schedules/{$id}", $payload);
    }

    private function recommendFor($groupId, ?string $type): void
    {
        if ($groupId) Group::whereKey($groupId)->update(['recommended_for' => $type ?? 'title']);
    }
}
