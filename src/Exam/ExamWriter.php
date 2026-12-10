<?php

declare(strict_types=1);

namespace App\Exam;

use App\Security\Staff;
use Doctrine\DBAL\Connection;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final readonly class ExamWriter
{
    public function __construct(private Connection $db)
    {
    }

    public function start(Staff $staff, int $patientId): int
    {
        return $this->db->transactional(function () use ($staff, $patientId): int {
            $this->requireAssignment($staff, $patientId);
            $id = $this->db->fetchOne(
                'INSERT INTO exam (patient_id, author_id) VALUES (?, ?)
                 ON CONFLICT (patient_id) WHERE signed_at IS NULL DO NOTHING RETURNING id',
                [$patientId, $staff->id],
            );
            if ($id === false) {
                throw new ExamProblem(409, 'This patient already has an open draft. Reload the chart to continue.');
            }

            $this->audit($staff, (int) $id, 'exam.created');

            return (int) $id;
        });
    }

    public function save(Staff $staff, int $patientId, int $examId, int $revision, ExamInput $input): void
    {
        $this->db->transactional(function () use ($staff, $patientId, $examId, $revision, $input): void {
            $exam = $this->lockExam($staff, $patientId, $examId);
            $this->requireDraft($exam, $revision);
            $this->db->executeStatement(
                'UPDATE exam SET od_acuity = ?, os_acuity = ?, od_pressure = ?, os_pressure = ?, notes = ?,
                 revision = revision + 1 WHERE id = ?',
                [...$input->values(), $examId],
            );
            $this->audit($staff, $examId, 'exam.saved');
        });
    }

    public function sign(Staff $staff, int $patientId, int $examId, int $revision): void
    {
        $this->db->transactional(function () use ($staff, $patientId, $examId, $revision): void {
            $exam = $this->lockExam($staff, $patientId, $examId);
            $this->requireDraft($exam, $revision);
            if ($exam['od_acuity'] === null || $exam['os_acuity'] === null
                || $exam['od_pressure'] === null || $exam['os_pressure'] === null) {
                throw new ExamProblem(422, 'Save the measurements for both eyes before signing.');
            }
            $this->db->executeStatement(
                'UPDATE exam SET signed_at = now(), signed_by = ?, revision = revision + 1 WHERE id = ?',
                [$staff->id, $examId],
            );
            $this->audit($staff, $examId, 'exam.signed');
        });
    }

    public function amend(Staff $staff, int $patientId, int $examId, ExamInput $input): int
    {
        return $this->db->transactional(function () use ($staff, $patientId, $examId, $input): int {
            $exam = $this->lockExam($staff, $patientId, $examId);
            if ($exam['signed_at'] === null) {
                throw new ExamProblem(409, 'Only a signed examination can be amended.');
            }
            $id = (int) $this->db->fetchOne(
                'INSERT INTO exam_amendment (exam_id, author_id, od_acuity, os_acuity, od_pressure, os_pressure, notes, reason)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?) RETURNING id',
                [$examId, $staff->id, ...$input->values(), $input->reason],
            );
            $this->audit($staff, $examId, 'exam.amended');

            return $id;
        });
    }

    private function requireAssignment(Staff $staff, int $patientId): void
    {
        if (!$staff->isClinician() || $this->db->fetchOne(
            'SELECT id FROM patient WHERE id = ? AND clinician_id = ? FOR SHARE',
            [$patientId, $staff->id],
        ) === false) {
            throw new NotFoundHttpException('Patient not found.');
        }
    }

    /** @return array<string, mixed> */
    private function lockExam(Staff $staff, int $patientId, int $examId): array
    {
        $this->requireAssignment($staff, $patientId);
        $exam = $this->db->fetchAssociative('SELECT * FROM exam WHERE patient_id = ? AND id = ? FOR UPDATE', [$patientId, $examId]);
        if ($exam === false) {
            throw new NotFoundHttpException('Examination not found.');
        }

        return $exam;
    }

    /** @param array<string, mixed> $exam */
    private function requireDraft(array $exam, int $revision): void
    {
        if ($exam['signed_at'] !== null) {
            throw new ExamProblem(409, 'Signed examinations are read-only. Add an amendment instead.');
        }
        if ((int) $exam['revision'] !== $revision) {
            throw new ExamProblem(409, 'This draft changed since you opened it. Reload the chart before saving.');
        }
    }

    private function audit(Staff $staff, int $examId, string $event): void
    {
        $this->db->insert('exam_audit', ['exam_id' => $examId, 'actor_id' => $staff->id, 'event' => $event]);
    }
}
