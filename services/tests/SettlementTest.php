<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../insights-api/src/Settlement.php';

class SettlementTest extends TestCase
{
    // ['Riley' => 750] becomes the rows Settlement::suggest expects
    private function balances(array $centsByName): array
    {
        $rows = [];
        foreach ($centsByName as $nickname => $cents) {
            $rows[] = ['nickname' => $nickname, 'balance_cents' => $cents];
        }

        return $rows;
    }

    // applies the suggested payments and returns what everyone is left with
    private function afterPaying(array $centsByName, array $suggestions): array
    {
        foreach ($suggestions as $payment) {
            $centsByName[$payment['from']['nickname']] += $payment['amount_cents'];
            $centsByName[$payment['to']['nickname']]   -= $payment['amount_cents'];
        }

        return $centsByName;
    }

    public function testNoPaymentsWhenEveryoneIsSquare(): void
    {
        $suggestions = Settlement::suggest($this->balances(['Riley' => 0, 'Sam' => 0]));

        $this->assertSame([], $suggestions);
    }

    public function testOneDebtorPaysOneCreditor(): void
    {
        $suggestions = Settlement::suggest($this->balances(['Riley' => 500, 'Sam' => -500]));

        $this->assertSame([
            ['from' => ['nickname' => 'Sam'], 'to' => ['nickname' => 'Riley'], 'amount_cents' => 500],
        ], $suggestions);
    }

    public function testBiggestDebtorPaysBiggestCreditorFirst(): void
    {
        $suggestions = Settlement::suggest($this->balances([
            'Riley' => 300, 'Jordan' => 900, 'Sam' => -1000, 'Alex' => -200,
        ]));

        $this->assertSame('Sam', $suggestions[0]['from']['nickname']);
        $this->assertSame('Jordan', $suggestions[0]['to']['nickname']);
        $this->assertSame(900, $suggestions[0]['amount_cents']);
    }

    public function testPeopleWhoAreSquareAreLeftOut(): void
    {
        $suggestions = Settlement::suggest($this->balances([
            'Riley' => 400, 'Jordan' => 0, 'Sam' => -400,
        ]));

        foreach ($suggestions as $payment) {
            $this->assertNotSame('Jordan', $payment['from']['nickname']);
            $this->assertNotSame('Jordan', $payment['to']['nickname']);
        }
    }

    public function testPaymentsLeaveEveryoneSquareInAtMostNMinusOnePayments(): void
    {
        $balances = ['Riley' => 1234, 'Jordan' => 766, 'Alex' => 1, 'Sam' => -1500, 'Kai' => -501];

        $suggestions = Settlement::suggest($this->balances($balances));

        foreach ($this->afterPaying($balances, $suggestions) as $nickname => $left) {
            $this->assertSame(0, $left, "$nickname should be square");
        }
        $this->assertLessThanOrEqual(count($balances) - 1, count($suggestions));
    }

    public function testEveryPaymentIsForAPositiveAmount(): void
    {
        $suggestions = Settlement::suggest($this->balances([
            'Riley' => 650, 'Jordan' => 399, 'Sam' => -700, 'Alex' => -349,
        ]));

        foreach ($suggestions as $payment) {
            $this->assertGreaterThan(0, $payment['amount_cents']);
        }
    }
}
