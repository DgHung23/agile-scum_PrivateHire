<?php
declare(strict_types=1);

use App\Adapters\CardGateway;

$now = new DateTimeImmutable('2026-12-09 12:00:00');

return [
    'F1 all major cards are accepted, including American Express' => function () use ($now) {
        assert_same('visa', CardGateway::tokenise('4242 4242 4242 4242', '08/29', '123', $now)['brand']);
        assert_same('mastercard', CardGateway::tokenise('5555555555554444', '08/29', '123', $now)['brand']);
        $amex = CardGateway::tokenise('378282246310005', '08/29', '1234', $now);
        assert_same('amex', $amex['brand']);
        assert_same('0005', $amex['last4']);
    },
    'NFR-12 the token never contains the card number' => function () use ($now) {
        $t = CardGateway::tokenise('4242424242424242', '08/29', '123', $now);
        assert_false(str_contains($t['token'], '4242424242424242'), 'card number in token');
    },
    'A wrong number, an expired card or a bad CVV is refused' => function () use ($now) {
        assert_false(CardGateway::tokenise('4242424242424241', '08/29', '123', $now)['ok'], 'luhn');
        assert_false(CardGateway::tokenise('4242424242424242', '11/26', '123', $now)['ok'], 'expired');
        assert_false(CardGateway::tokenise('378282246310005', '08/29', '123', $now)['ok'], 'amex needs 4 digits');
    },
    'F4 the bank declines the test card 4000 0000 0000 0002' => function () use ($now) {
        $t = CardGateway::tokenise('4000000000000002', '08/29', '123', $now);
        assert_false(CardGateway::authorise($t['token'], 1530)['ok'], 'declined');
    },
    'F7 later charges use the saved token; card 0341 fails later' => function () use ($now) {
        $ok = CardGateway::tokenise('4242424242424242', '08/29', '123', $now);
        assert_true(CardGateway::charge($ok['token'], 2000)['ok'], 'charged');
        $later = CardGateway::tokenise('4000000000000341', '08/29', '123', $now);
        assert_true(CardGateway::authorise($later['token'], 1530)['ok'], 'first payment');
        assert_false(CardGateway::charge($later['token'], 2000)['ok'], 'later charge');
    },
];
