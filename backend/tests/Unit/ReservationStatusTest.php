<?php

namespace Tests\Unit;

use App\Models\Rezervacija;
use Tests\TestCase;

class ReservationStatusTest extends TestCase
{
    public function test_deadline_is_exclusive_and_does_not_override_terminal_states(): void
    {
        $this->freezeSecond();
        $reservation = new Rezervacija([
            'apmaksas_statuss' => 'neapmaksata',
            'sakuma_laiks' => now()->addDay(),
            'expires_at' => now()->addSecond(),
        ]);
        $this->assertSame('pending_payment', $reservation->reservation_status);
        $this->travel(1)->second();
        $this->assertSame('expired', $reservation->reservation_status);

        $reservation->cancelled_at = now()->subSecond();
        $this->assertSame('cancelled', $reservation->reservation_status);
        $reservation->cancelled_at = null;
        $reservation->apmaksas_statuss = 'apmaksata';
        $this->assertSame('confirmed', $reservation->reservation_status);
    }
}
