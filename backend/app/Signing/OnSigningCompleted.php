<?php

namespace App\Signing;

use App\Models\DokumentaParaksts;

interface OnSigningCompleted
{
    /** Runs in the signature transaction before the final PDF is archived. */
    public function complete(DokumentaParaksts $last): void;
}
