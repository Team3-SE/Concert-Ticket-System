<?php

namespace Tests\Unit;

use App\Models\Concert;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ConcertDisplayStatusTest extends TestCase
{
    public function test_paused_concert_has_its_own_display_status_and_cannot_be_booked(): void
    {
        $concert = new Concert;
        $concert->status = Concert::STATUS_PAUSED;
        $concert->event_datetime = Carbon::now()->addDay();

        $this->assertSame(Concert::STATUS_PAUSED, $concert->displayStatus());
        $this->assertFalse($concert->canBook());
    }

    public function test_paused_concert_with_expired_sale_window_displays_as_closed(): void
    {
        $concert = new Concert;
        $concert->status = Concert::STATUS_PAUSED;
        $concert->sale_end_datetime = Carbon::now()->subMinute();
        $concert->event_datetime = Carbon::now()->addDay();

        $this->assertSame(Concert::DISPLAY_SALE_CLOSED, $concert->displayStatus());
        $this->assertFalse($concert->canBook());
    }

    public function test_completed_concert_can_be_reopened_for_check_in_without_reopening_sales(): void
    {
        $concert = new Concert;
        $concert->status = Concert::STATUS_CLOSED;
        $concert->event_datetime = Carbon::now()->subDay();

        $this->assertSame(Concert::STATUS_CLOSED, $concert->displayStatus());
        $this->assertFalse($concert->canBook());
    }

    public function test_sold_out_concert_becomes_completed_after_its_event(): void
    {
        $concert = new Concert;
        $concert->status = Concert::STATUS_SOLD_OUT;
        $concert->event_datetime = Carbon::now()->subDay();

        $this->assertSame(Concert::DISPLAY_COMPLETED, $concert->displayStatus());
    }
}
