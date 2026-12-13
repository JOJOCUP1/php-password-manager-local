<?php
declare(strict_types=1);

/**
 * PasswordGenerator
 *
 * Generates cryptographically-random passwords based on caller-supplied
 * composition parameters.  Counts may be expressed as absolute units or
 * as percentages of the total length.
 *
 * Usage example
 * -------------
 *   $gen = new PasswordGenerator();
 *   echo $gen->generate(12, 3, 3, 3, 3);      // absolute counts
 *   echo $gen->generate(12, 25, 25, 25, 25, true); // 25 % each
 */
class PasswordGenerator
{
    private const LOWERCASE = 'abcdefghijklmnopqrstuvwxyz';
    private const UPPERCASE = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';
    private const DIGITS    = '0123456789';
    private const SPECIALS  = '!@#$%^&*()-_=+[]{}|;:,.<>?';

    /**
     * Generate a password.
     *
     * @param int  $length      Total character count (≥ 4).
     * @param int  $lower       Lowercase count / percentage.
     * @param int  $upper       Uppercase count / percentage.
     * @param int  $specials    Special-character count / percentage.
     * @param int  $digits      Digit count / percentage.
     * @param bool $usePercent  When true the four counts are treated as %.
     *
     * @throws InvalidArgumentException
     * @throws RuntimeException
     */
    public function generate(
        int  $length,
        int  $lower    = 0,
        int  $upper    = 0,
        int  $specials = 0,
        int  $digits   = 0,
        bool $usePercent = false
    ): string {

        if ($length < 4) {
            throw new InvalidArgumentException('Length must be at least 4.');
        }

        // Convert percentages → absolute counts
        if ($usePercent) {
            $lower    = (int) round($length * $lower    / 100);
            $upper    = (int) round($length * $upper    / 100);
            $specials = (int) round($length * $specials / 100);
            $digits   = (int) round($length * $digits   / 100);
        }

        // If all counts are zero, fill everything with mixed characters
        if ($lower === 0 && $upper === 0 && $specials === 0 && $digits === 0) {
            $lower  = (int) ceil($length / 4);
            $upper  = (int) ceil($length / 4);
            $digits = (int) ceil($length / 4);
            $specials = $length - $lower - $upper - $digits;
        }

        $total = $lower + $upper + $specials + $digits;
        if ($total > $length) {
            throw new InvalidArgumentException(
                "Sum of character-type counts ({$total}) exceeds total length ({$length})."
            );
        }

        // Fill remainder with lowercase
        $extra = $length - $total;
        $lower += $extra;

        // Build the raw character pool
        $chars  = $this->pick(self::LOWERCASE, $lower);
        $chars .= $this->pick(self::UPPERCASE, $upper);
        $chars .= $this->pick(self::SPECIALS,  $specials);
        $chars .= $this->pick(self::DIGITS,    $digits);

        // Shuffle using a cryptographically secure algorithm
        return $this->shuffle($chars);
    }

    /** Pick $count random characters from $charset. */
    private function pick(string $charset, int $count): string
    {
        $max    = strlen($charset) - 1;
        $result = '';
        for ($i = 0; $i < $count; $i++) {
            $result .= $charset[random_int(0, $max)];
        }
        return $result;
    }

    /** Fisher-Yates shuffle on a string using random_int. */
    private function shuffle(string $str): string
    {
        $arr = str_split($str);
        $n   = count($arr);
        for ($i = $n - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$arr[$i], $arr[$j]] = [$arr[$j], $arr[$i]];
        }
        return implode('', $arr);
    }
}
