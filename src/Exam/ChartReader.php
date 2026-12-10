<?php

declare(strict_types=1);

namespace App\Exam;

use App\Security\Staff;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final readonly class ChartReader
{
    private const PAGE_SIZE = 20;

    public function __construct(private Connection $db)
    {
    }

    /** @return array{items: list<array<string, int|string>>, nextCursor: ?int} */
    public function patients(Staff $staff, string $query, int $after): array
    {
        $sql = 'SELECT id, mrn, first_name, last_name, birth_date FROM patient WHERE id > ?';
        $params = [$after];
        if ($staff->isClinician()) {
            $sql .= ' AND clinician_id = ?';
            $params[] = $staff->id;
        }
        if ($query !== '') {
            $sql .= " AND strpos(lower(first_name || ' ' || last_name || ' ' || mrn), lower(?)) > 0";
            $params[] = $query;
        }

        $rows = $this->db->fetchAllAssociative($sql.' ORDER BY id LIMIT '.(self::PAGE_SIZE + 1), $params);
        $items = array_map(self::patient(...), array_slice($rows, 0, self::PAGE_SIZE));

        return [
            'items' => $items,
            'nextCursor' => count($rows) > self::PAGE_SIZE ? (int) $rows[self::PAGE_SIZE - 1]['id'] : null,
        ];
    }

    /** @return array{patient: array<string, int|string>, exams: list<array<string, mixed>>, nextExam: ?int} */
    public function chart(Staff $staff, int $patientId, ?int $before): array
    {
        $sql = 'SELECT id, mrn, first_name, last_name, birth_date FROM patient WHERE id = ?';
        $params = [$patientId];
        if ($staff->isClinician()) {
            $sql .= ' AND clinician_id = ?';
            $params[] = $staff->id;
        }
        $row = $this->db->fetchAssociative($sql, $params);
        if ($row === false) {
            throw new NotFoundHttpException('Patient not found.');
        }

        $result = ['patient' => self::patient($row), 'exams' => [], 'nextExam' => null];
        if (!$staff->isClinician()) {
            return $result;
        }

        $sql = <<<'SQL'
            SELECT e.*, author.display_name AS author_name, signer.display_name AS signer_name
            FROM exam e JOIN staff author ON author.id = e.author_id
            LEFT JOIN staff signer ON signer.id = e.signed_by
            WHERE e.patient_id = ?
            SQL;
        $params = [$patientId];
        if ($before !== null) {
            $sql .= ' AND e.id < ?';
            $params[] = $before;
        }

        $rows = $this->db->fetchAllAssociative($sql.' ORDER BY e.id DESC LIMIT '.(self::PAGE_SIZE + 1), $params);
        $page = array_slice($rows, 0, self::PAGE_SIZE);
        $amendments = $this->amendments(array_map(static fn (array $exam): int => (int) $exam['id'], $page));
        $result['exams'] = array_map(static function (array $exam) use ($amendments): array {
            $id = (int) $exam['id'];

            return [
                'id' => $id,
                'revision' => (int) $exam['revision'],
                'status' => $exam['signed_at'] === null ? 'draft' : 'signed',
                'createdAt' => self::timestamp((string) $exam['created_at']),
                'author' => (string) $exam['author_name'],
                'signedAt' => $exam['signed_at'] === null ? null : self::timestamp((string) $exam['signed_at']),
                'signer' => $exam['signer_name'],
                'measurements' => self::measurements($exam),
                'amendments' => $amendments[$id] ?? [],
            ];
        }, $page);
        $result['nextExam'] = count($rows) > self::PAGE_SIZE ? (int) $rows[self::PAGE_SIZE - 1]['id'] : null;

        return $result;
    }

    /** @param list<int> $examIds
     *  @return array<int, list<array<string, mixed>>>
     */
    private function amendments(array $examIds): array
    {
        if ($examIds === []) {
            return [];
        }

        $rows = $this->db->fetchAllAssociative(
            'SELECT a.*, s.display_name FROM exam_amendment a JOIN staff s ON s.id = a.author_id
             WHERE a.exam_id IN (?) ORDER BY a.id',
            [$examIds], [ArrayParameterType::INTEGER],
        );
        $result = [];
        foreach ($rows as $row) {
            $result[(int) $row['exam_id']][] = [
                'id' => (int) $row['id'],
                'author' => (string) $row['display_name'],
                'createdAt' => self::timestamp((string) $row['created_at']),
                'reason' => (string) $row['reason'],
                'measurements' => self::measurements($row),
            ];
        }

        return $result;
    }

    /** @param array<string, mixed> $row
     *  @return array<string, int|string>
     */
    private static function patient(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'mrn' => (string) $row['mrn'],
            'firstName' => (string) $row['first_name'],
            'lastName' => (string) $row['last_name'],
            'birthDate' => (string) $row['birth_date'],
        ];
    }

    /** @param array<string, mixed> $row
     *  @return array<string, int|string|null>
     */
    private static function measurements(array $row): array
    {
        return [
            'odAcuity' => $row['od_acuity'] === null ? null : (int) $row['od_acuity'],
            'osAcuity' => $row['os_acuity'] === null ? null : (int) $row['os_acuity'],
            'odPressure' => $row['od_pressure'] === null ? null : (int) $row['od_pressure'],
            'osPressure' => $row['os_pressure'] === null ? null : (int) $row['os_pressure'],
            'notes' => (string) $row['notes'],
        ];
    }

    private static function timestamp(string $value): string
    {
        return (new \DateTimeImmutable($value))->format(DATE_ATOM);
    }
}
