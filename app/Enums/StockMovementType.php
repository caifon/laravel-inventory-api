<?php

namespace App\Enums;

enum StockMovementType: string
{
    case In = 'entrada';
    case Out = 'saida';

    /** Sinal aplicado ao saldo: entrada soma, saída subtrai. */
    public function sign(): int
    {
        return $this === self::In ? 1 : -1;
    }

    public function label(): string
    {
        return $this === self::In ? 'Entrada' : 'Saída';
    }
}
