<?php
declare(strict_types=1);

use App\Core\Clock;

return [
    'the simulated clock can be fixed and released' => function () {
        Clock::setFixed(new DateTimeImmutable('2026-12-10 14:00:00'));
        assert_same('2026-12-10 14:00:00', Clock::now()->format('Y-m-d H:i:s'));
        Clock::setFixed(null);
        assert_true(Clock::now() instanceof DateTimeImmutable, 'real time again');
    },
];
