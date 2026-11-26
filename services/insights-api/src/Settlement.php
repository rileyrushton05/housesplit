<?php

// suggests the fewest payments to settle up. greedy: the biggest debtor pays the
// biggest creditor as much as they can, then repeat. nothing is saved.
class Settlement
{
    // balance_cents: positive = owed money, negative = owes money
    public static function suggest(array $balances): array
    {
        $creditors = [];
        $debtors   = [];

        foreach ($balances as $person) {
            if ($person['balance_cents'] > 0) {
                $creditors[] = $person;
            } elseif ($person['balance_cents'] < 0) {
                // store debts as positive numbers
                $person['balance_cents'] = -$person['balance_cents'];
                $debtors[] = $person;
            }
        }

        $suggestions = [];

        while ($creditors !== [] && $debtors !== []) {
            $creditors = self::biggestFirst($creditors);
            $debtors   = self::biggestFirst($debtors);

            $amount = min($debtors[0]['balance_cents'], $creditors[0]['balance_cents']);

            $suggestions[] = [
                'from'         => self::person($debtors[0]),
                'to'           => self::person($creditors[0]),
                'amount_cents' => $amount,
            ];

            $debtors[0]['balance_cents']   -= $amount;
            $creditors[0]['balance_cents'] -= $amount;

            // drop whoever is now square
            if ($debtors[0]['balance_cents'] === 0) {
                array_shift($debtors);
            }
            if ($creditors[0]['balance_cents'] === 0) {
                array_shift($creditors);
            }
        }

        return $suggestions;
    }

    private static function biggestFirst(array $people): array
    {
        usort($people, function ($a, $b) {
            return $b['balance_cents'] <=> $a['balance_cents'];
        });

        return $people;
    }

    private static function person(array $person): array
    {
        return ['nickname' => $person['nickname']];
    }
}
