<?php

declare(strict_types=1);

namespace App\Exam;

final readonly class ExamInput
{
    private function __construct(
        public int $odAcuity,
        public int $osAcuity,
        public int $odPressure,
        public int $osPressure,
        public string $notes,
        public string $reason,
    ) {
    }

    /** @param array<mixed> $input */
    public static function from(array $input, bool $isAmendment = false): self
    {
        $errors = [];
        $odAcuity = self::number($input, 'odAcuity', 10, 800, $errors);
        $osAcuity = self::number($input, 'osAcuity', 10, 800, $errors);
        $odPressure = self::number($input, 'odPressure', 1, 100, $errors);
        $osPressure = self::number($input, 'osPressure', 1, 100, $errors);
        $notes = $input['notes'] ?? '';
        $reason = $isAmendment ? ($input['reason'] ?? '') : '';

        if (!is_string($notes) || mb_strlen($notes) > 1000 || str_contains($notes, "\0")) {
            $errors['notes'] = 'Use up to 1,000 characters with no control nulls.';
        }
        if ($isAmendment && (!is_string($reason) || trim($reason) === '' || mb_strlen($reason) > 300 || str_contains($reason, "\0"))) {
            $errors['reason'] = 'Enter a correction reason of 1 to 300 characters.';
        }
        if ($errors !== [] || !is_string($notes) || !is_string($reason)) {
            throw new ExamProblem(422, 'Review the highlighted examination fields.', $errors);
        }

        return new self($odAcuity, $osAcuity, $odPressure, $osPressure, trim($notes), trim($reason));
    }

    /** @param array<mixed> $input */
    public static function revision(array $input): int
    {
        $revision = $input['revision'] ?? null;
        if (!is_int($revision) || $revision < 1 || $revision > 2147483647) {
            throw new ExamProblem(422, 'A valid draft revision is required.');
        }

        return $revision;
    }

    /**
     * @param array<mixed> $input
     * @param array<string, string> $errors
     */
    private static function number(array $input, string $key, int $min, int $max, array &$errors): int
    {
        $value = $input[$key] ?? null;
        if (!is_int($value) || $value < $min || $value > $max) {
            $errors[$key] = sprintf('Enter a whole number from %d to %d.', $min, $max);

            return $min;
        }

        return $value;
    }

    /** @return array{int, int, int, int, string} */
    public function values(): array
    {
        return [$this->odAcuity, $this->osAcuity, $this->odPressure, $this->osPressure, $this->notes];
    }
}
