<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class PruneExpiredMerchantActivationCodeCiphertexts extends Command
{
    protected $signature = 'nfc:prune-expired-activation-code-ciphertexts';

    protected $description = 'Hapus ciphertext kode aktivasi yang sudah kedaluwarsa.';

    public function handle(): int
    {
        DB::table('merchant_activation_codes')
            ->where('status', 'active')
            ->where('expires_at', '<=', now())
            ->whereNotNull('code_ciphertext')
            ->update(['code_ciphertext' => null, 'updated_at' => now()]);

        return self::SUCCESS;
    }
}
