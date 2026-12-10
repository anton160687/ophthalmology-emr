<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261210000100 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create staff, patient charts, exam records, amendments and the write audit.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE staff (
                id integer GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                email varchar(180) NOT NULL UNIQUE,
                display_name varchar(120) NOT NULL,
                password_hash varchar(255) NOT NULL,
                role varchar(20) NOT NULL CHECK (role IN ('CLINICIAN', 'REGISTRAR'))
            )
            SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE patient (
                id integer GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                mrn varchar(24) NOT NULL UNIQUE,
                first_name varchar(80) NOT NULL,
                last_name varchar(80) NOT NULL,
                birth_date date NOT NULL,
                clinician_id integer NOT NULL REFERENCES staff(id)
            )
            SQL);
        $this->addSql('CREATE INDEX patient_clinician_idx ON patient (clinician_id, id)');
        $this->addSql(<<<'SQL'
            CREATE TABLE exam (
                id integer GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                patient_id integer NOT NULL REFERENCES patient(id),
                author_id integer NOT NULL REFERENCES staff(id),
                created_at timestamptz NOT NULL DEFAULT now(),
                revision integer NOT NULL DEFAULT 1 CHECK (revision > 0),
                od_acuity integer CHECK (od_acuity BETWEEN 10 AND 800),
                os_acuity integer CHECK (os_acuity BETWEEN 10 AND 800),
                od_pressure integer CHECK (od_pressure BETWEEN 1 AND 100),
                os_pressure integer CHECK (os_pressure BETWEEN 1 AND 100),
                notes varchar(1000) NOT NULL DEFAULT '',
                signed_by integer REFERENCES staff(id),
                signed_at timestamptz,
                CHECK ((signed_at IS NULL AND signed_by IS NULL) OR
                       (signed_at IS NOT NULL AND signed_by IS NOT NULL AND
                        od_acuity IS NOT NULL AND os_acuity IS NOT NULL AND
                        od_pressure IS NOT NULL AND os_pressure IS NOT NULL))
            )
            SQL);
        $this->addSql('CREATE INDEX exam_patient_history_idx ON exam (patient_id, id DESC)');
        $this->addSql('CREATE UNIQUE INDEX exam_one_draft_idx ON exam (patient_id) WHERE signed_at IS NULL');
        $this->addSql(<<<'SQL'
            CREATE TABLE exam_amendment (
                id integer GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                exam_id integer NOT NULL REFERENCES exam(id),
                author_id integer NOT NULL REFERENCES staff(id),
                created_at timestamptz NOT NULL DEFAULT now(),
                od_acuity integer NOT NULL CHECK (od_acuity BETWEEN 10 AND 800),
                os_acuity integer NOT NULL CHECK (os_acuity BETWEEN 10 AND 800),
                od_pressure integer NOT NULL CHECK (od_pressure BETWEEN 1 AND 100),
                os_pressure integer NOT NULL CHECK (os_pressure BETWEEN 1 AND 100),
                notes varchar(1000) NOT NULL,
                reason varchar(300) NOT NULL CHECK (length(trim(reason)) > 0)
            )
            SQL);
        $this->addSql('CREATE INDEX exam_amendment_history_idx ON exam_amendment (exam_id, id)');
        $this->addSql(<<<'SQL'
            CREATE TABLE exam_audit (
                id integer GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                exam_id integer NOT NULL REFERENCES exam(id),
                actor_id integer NOT NULL REFERENCES staff(id),
                event varchar(20) NOT NULL CHECK (event IN ('exam.created', 'exam.saved', 'exam.signed', 'exam.amended')),
                created_at timestamptz NOT NULL DEFAULT now()
            )
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->abortIf(true, 'This migration creates clinical records; dropping it is not an automated rollback.');
    }
}
