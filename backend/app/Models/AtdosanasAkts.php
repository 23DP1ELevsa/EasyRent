<?php

namespace App\Models;

final class AtdosanasAkts extends NodosanasAkts
{
    protected $table = 'atdosanas_akts';

    protected const VERSIJA = AtdosanasVersija::class;

    protected const FOTO = AtdosanasFoto::class;

    protected const DARBIBA = AtdosanasDarbiba::class;
}
