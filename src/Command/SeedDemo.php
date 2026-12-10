<?php

declare(strict_types=1);

namespace App\Command;

use App\Exam\ExamInput;
use App\Exam\ExamWriter;
use App\Security\Staff;
use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\When;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

#[When('dev')]
#[AsCommand(name: 'app:seed-demo', description: 'Seed a fresh demo database with synthetic staff and patient records.')]
final readonly class SeedDemo
{
    public function __construct(
        private Connection $db,
        private ExamWriter $exams,
        private UserPasswordHasherInterface $hasher,
        #[Autowire('%env(DEMO_PASSWORD)%')] private string $password,
    ) {
    }

    public function __invoke(OutputInterface $output): int
    {
        if (strlen($this->password) < 12 || strlen($this->password) > 72) {
            $output->writeln('<error>DEMO_PASSWORD must contain 12 to 72 bytes.</error>');

            return Command::INVALID;
        }

        $seeded = $this->db->transactional(function (): bool {
            $this->db->executeStatement('LOCK TABLE staff IN SHARE ROW EXCLUSIVE MODE');
            if ((int) $this->db->fetchOne('SELECT COUNT(*) FROM staff') !== 0) {
                return false;
            }

            $clinician = $this->staff('clinician@example.test', 'Dr. Alex Mercer', 'CLINICIAN');
            $peer = $this->staff('second.clinician@example.test', 'Dr. Sam Reed', 'CLINICIAN');
            $this->staff('registrar@example.test', 'Taylor Gray', 'REGISTRAR');

            $jules = $this->patient('DEMO-1041', 'Jules', 'Avery', '1972-09-14', $clinician);
            $this->patient('DEMO-1042', 'Sasha', 'Lin', '1986-03-22', $clinician);
            $this->patient('DEMO-1043', 'Morgan', 'Vale', '1964-01-19', $peer);

            $exam = $this->exams->start($clinician, $jules);
            $this->exams->save($clinician, $jules, $exam, 1, ExamInput::from([
                'odAcuity' => 25, 'osAcuity' => 30, 'odPressure' => 15, 'osPressure' => 16,
                'notes' => 'Synthetic baseline examination for the demonstration.',
            ]));
            $this->exams->sign($clinician, $jules, $exam, 2);

            return true;
        });

        $output->writeln($seeded
            ? 'Synthetic records created. Sign in with clinician@example.test or registrar@example.test.'
            : 'No records were changed. Demo seeding only runs when the staff table is empty.');

        return Command::SUCCESS;
    }

    private function staff(string $email, string $name, string $role): Staff
    {
        $hash = $this->hasher->hashPassword(new Staff(0, $email, $name, $role, ''), $this->password);
        $id = (int) $this->db->fetchOne(
            'INSERT INTO staff (email, display_name, role, password_hash) VALUES (?, ?, ?, ?) RETURNING id',
            [$email, $name, $role, $hash],
        );

        return new Staff($id, $email, $name, $role, $hash);
    }

    private function patient(string $mrn, string $first, string $last, string $birth, Staff $owner): int
    {
        return (int) $this->db->fetchOne(
            'INSERT INTO patient (mrn, first_name, last_name, birth_date, clinician_id) VALUES (?, ?, ?, ?, ?) RETURNING id',
            [$mrn, $first, $last, $birth, $owner->id],
        );
    }
}
