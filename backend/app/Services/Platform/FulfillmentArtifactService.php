<?php

namespace App\Services\Platform;

use App\Models\FulfillmentArtifact;
use App\Models\PlatformOrderItem;
use App\Services\Audit\AuditLogService;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class FulfillmentArtifactService
{
    public function __construct(private readonly AuditLogService $audit) {}

    public function create(PlatformOrderItem $item, string $activationCode): FulfillmentArtifact
    {
        $key = (string) config('services.tapzy.artifact_key');
        if ($key === '') {
            throw new \RuntimeException('TAPZY_ARTIFACT_KEY belum dikonfigurasi.');
        }
        $iv = random_bytes(12);
        $tag = '';
        $plaintext = json_encode(['activation_code' => $activationCode], JSON_THROW_ON_ERROR);
        $ciphertext = openssl_encrypt($plaintext, 'aes-256-gcm', hash('sha256', $key, true), OPENSSL_RAW_DATA, $iv, $tag);
        if ($ciphertext === false) {
            throw new \RuntimeException('Artifact encryption failed.');
        }
        $path = 'fulfillment/'.now()->format('Y/m/').Str::uuid().'.bin';
        $payload = base64_encode($iv.$tag.$ciphertext);
        Storage::disk('local')->put($path, $payload);

        $artifact = FulfillmentArtifact::create([
            'platform_order_id' => $item->platform_order_id,
            'platform_order_item_id' => $item->id,
            'version' => 1,
            'attempt' => 1,
            'storage_disk' => 'local',
            'storage_path' => $path,
            'checksum' => hash('sha256', $payload),
            'encryption_key_id' => config('services.tapzy.artifact_key_id'),
            'status' => 'ready',
            'idempotency_key' => 'artifact:'.$item->id.':1',
            'created_at' => now(),
            'expires_at' => now()->addDays(7),
        ]);
        $actor = $item->order()->with('creator')->firstOrFail()->creator;
        $this->audit->recordPlatform('fulfillment_artifact.created', FulfillmentArtifact::class, $artifact->id, $actor, [], ['item_id' => $item->id, 'expires_at' => $artifact->expires_at->utc()->toIso8601String()]);

        return $artifact;
    }
}
