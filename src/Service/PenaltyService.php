<?php
declare(strict_types=1);

namespace App\Service;

use App\Utility\LegacyShape;
use Cake\ORM\Locator\LocatorAwareTrait;

/**
 * Penalty related queries.
 */
class PenaltyService
{
    use LocatorAwareTrait;

    /**
     * The "Wall of Shame": the player with the most penalties overall and per penalty type / keyword.
     *
     * @return array<string, array<string, mixed>> Keyed by wall entry; each a legacy row ['Player' => ['name'], 0 => ['penalties' => n]] or [] when none
     */
    public function wallOfShame(): array
    {
        $entries = [
            'penalties' => [],
            'warnings' => ['Penalties.type' => 'Warning'],
            'kicks' => ['Penalties.type' => 'Kick'],
            'tempbans' => ['Penalties.type' => 'TempBan'],
            'curses' => ['Penalties.keyword' => 'cuss'],
            'spam warnings' => ['Penalties.keyword' => 'spam'],
        ];
        $table = $this->fetchTable('Penalties');
        $data = [];
        foreach ($entries as $key => $conditions) {
            $query = $table->find();
            $row = $query
                ->select(['penalties' => $query->func()->count('Players.name'), 'Players.name'])
                ->leftJoinWith('Players')
                ->where($conditions)
                ->groupBy(['Players.name'])
                ->orderBy(['penalties' => 'DESC'])
                ->limit(1)
                ->disableHydration()
                ->first();
            $data[$key] = $row ? [
                'Player' => ['name' => $row['_matchingData']['Players']['name']],
                0 => ['penalties' => $row['penalties']],
            ] : [];
        }

        return $data;
    }

    /**
     * One penalty with the client and the admin who issued it.
     *
     * @param int|string $id Penalty id
     * @return array<string, mixed>|null
     */
    public function detail(int|string $id): ?array
    {
        $row = $this->fetchTable('Penalties')->find()
            ->contain(['Players', 'Admins'])
            ->where(['Penalties.id' => (int)$id])
            ->disableHydration()
            ->first();

        return $row ? LegacyShape::row($row, 'Penalty') : null;
    }

    /**
     * Active penalties of a client.
     *
     * @param int|string $b3ClientId B3 client id
     * @return array<int, array<string, mixed>>
     */
    public function forClient(int|string $b3ClientId): array
    {
        $rows = $this->fetchTable('Penalties')->find()
            ->contain(['Players', 'Admins'])
            ->where(['Penalties.client_id' => (int)$b3ClientId, 'Penalties.inactive' => 0])
            ->disableHydration()
            ->all();

        return LegacyShape::rows($rows, 'Penalty');
    }
}
