<?php

declare(strict_types=1);

namespace Wemart\Painel\Repository;

use PDO;
use Wemart\Painel\Support\Database;
use Wemart\Painel\Support\SetupError;

final class ClassificationRepository
{
    private const FIELDS = ['blue_max', 'green_max', 'yellow_max'];

    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /** @return array{blue_max:float,green_max:float,yellow_max:float} */
    public function globalLimits(): array
    {
        $row = $this->pdo->query('SELECT blue_max, green_max, yellow_max FROM wsp_classification_settings WHERE id = 1')->fetch();
        if ($row === false) {
            throw new SetupError('Os limites iniciais não foram criados. Importe database/schema.sql novamente.');
        }
        return self::limits($row);
    }

    /** @param array{blue_max:float,green_max:float,yellow_max:float} $limits */
    public function saveGlobal(array $limits): void
    {
        $this->pdo->prepare('UPDATE wsp_classification_settings SET blue_max = ?, green_max = ?, yellow_max = ?, updated_at = ? WHERE id = 1')
            ->execute([$limits['blue_max'], $limits['green_max'], $limits['yellow_max'], Database::now()]);
    }

    /** @return array<string,array{limits:?array,result_type:?string,campaign_name:string}> indexado pelo ID da campanha */
    public function campaignSettings(int $accountId): array
    {
        $statement = $this->pdo->prepare('SELECT * FROM wsp_campaign_settings WHERE account_id = ?');
        $statement->execute([$accountId]);
        $settings = [];
        foreach ($statement->fetchAll() as $row) {
            $settings[$row['campaign_id']] = [
                'limits' => $row['blue_max'] === null ? null : self::limits($row),
                'result_type' => $row['result_type'],
                'campaign_name' => $row['campaign_name'],
            ];
        }
        return $settings;
    }

    /** Sem limites e sem tipo escolhido, a campanha volta a seguir somente a configuração global. */
    public function saveCampaign(int $accountId, string $campaignId, string $name, ?array $limits, ?string $resultType): void
    {
        if ($limits === null && $resultType === null) {
            $this->pdo->prepare('DELETE FROM wsp_campaign_settings WHERE account_id = ? AND campaign_id = ?')->execute([$accountId, $campaignId]);
            return;
        }
        $this->pdo->prepare(
            'INSERT INTO wsp_campaign_settings (account_id, campaign_id, campaign_name, blue_max, green_max, yellow_max, result_type, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE campaign_name = VALUES(campaign_name), blue_max = VALUES(blue_max), green_max = VALUES(green_max),
                yellow_max = VALUES(yellow_max), result_type = VALUES(result_type), updated_at = VALUES(updated_at)'
        )->execute([
            $accountId, $campaignId, mb_substr($name, 0, 400),
            $limits['blue_max'] ?? null, $limits['green_max'] ?? null, $limits['yellow_max'] ?? null,
            $resultType, Database::now(),
        ]);
    }

    private static function limits(array $row): array
    {
        return array_map('floatval', array_intersect_key($row, array_flip(self::FIELDS)));
    }
}
