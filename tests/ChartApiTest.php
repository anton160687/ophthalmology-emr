<?php

declare(strict_types=1);

namespace App\Tests;

use App\Kernel;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class ChartApiTest extends WebTestCase
{
    private const PLAN = ['odAcuity' => 25, 'osAcuity' => 30, 'odPressure' => 14, 'osPressure' => 16, 'notes' => 'Synthetic exam'];

    private KernelBrowser $client;
    private Connection $db;
    private string $password;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $db = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $db);
        $this->db = $db;
        self::assertSame('ophthalmology_test', $this->db->fetchOne('SELECT current_database()'), 'Use the dedicated test database.');
        $this->db->executeStatement('TRUNCATE exam_audit, exam_amendment, exam, patient, staff RESTART IDENTITY');
        $this->password = bin2hex(random_bytes(16));
        $hash = password_hash($this->password, PASSWORD_BCRYPT, ['cost' => 4]);
        $this->staff('clinician@example.test', 'CLINICIAN', $hash);
        $this->staff('registrar@example.test', 'REGISTRAR', $hash);
        $this->staff('peer@example.test', 'CLINICIAN', $hash);
        $this->patient('DEMO-1', 'Jules', 1);
        $this->patient('DEMO-2', 'Morgan', 3);
    }

    protected static function getKernelClass(): string
    {
        return Kernel::class;
    }

    public function testSessionRoleAndPatientAssignmentAreEnforced(): void
    {
        $this->client->request('GET', '/api/patients');
        self::assertResponseStatusCodeSame(401);
        $csrf = $this->signIn('clinician@example.test');
        $this->client->request('GET', '/api/patients');
        self::assertResponseIsSuccessful();
        self::assertTrue($this->client->getResponse()->headers->hasCacheControlDirective('no-store'));
        self::assertSame([1], array_column($this->body()['items'], 'id'));
        $this->client->request('GET', '/api/patients/2');
        self::assertResponseStatusCodeSame(404);
        $this->send('POST', '/api/patients/2/exams', [], $csrf);
        self::assertResponseStatusCodeSame(404);
        $this->send('POST', '/api/patients/1/exams', [], 'invalid-token');
        self::assertResponseStatusCodeSame(403);
        $this->send('POST', '/api/patients/1/exams', [], $csrf);
        self::assertResponseStatusCodeSame(201);
        $exam = $this->body()['id'];
        $this->send('PUT', '/api/patients/1/exams/'.$exam, [...self::PLAN, 'revision' => 1], $csrf);
        self::assertResponseStatusCodeSame(204);

        $this->client->request('GET', '/api/session');
        $this->client->followRedirects();
        $this->client->request('POST', '/api/logout', ['_csrf_token' => $this->body()['logoutCsrf']]);
        self::assertResponseIsSuccessful();
        self::assertNull($this->body()['staff']);
        $this->client->request('GET', '/api/patients/1');
        self::assertResponseStatusCodeSame(401);

        $registrarCsrf = $this->signIn('registrar@example.test');
        $this->client->request('GET', '/api/patients/1');
        self::assertResponseIsSuccessful();
        self::assertSame('DEMO-1', $this->body()['patient']['mrn']);
        self::assertSame([], $this->body()['exams']);
        self::assertStringNotContainsString('Synthetic exam', (string) $this->client->getResponse()->getContent());
        $this->send('PUT', '/api/patients/1/exams/'.$exam, [...self::PLAN, 'revision' => 2], $registrarCsrf);
        self::assertResponseStatusCodeSame(403);
    }

    public function testExamRejectsStaleRevisionsAndPreservesTheSignedOriginal(): void
    {
        $csrf = $this->signIn('clinician@example.test');
        $this->send('POST', '/api/patients/1/exams', [], $csrf);
        self::assertResponseStatusCodeSame(201);
        $path = '/api/patients/1/exams/'.$this->body()['id'];
        $this->send('POST', '/api/patients/1/exams', [], $csrf);
        self::assertResponseStatusCodeSame(409);
        $this->send('POST', $path.'/sign', ['revision' => 1], $csrf);
        self::assertResponseStatusCodeSame(422);
        $this->send('PUT', $path, [...self::PLAN, 'revision' => 1, 'osPressure' => -5], $csrf);
        self::assertResponseStatusCodeSame(422);
        self::assertArrayHasKey('osPressure', $this->body()['fields']);
        $this->send('PUT', $path, [...self::PLAN, 'revision' => 1], $csrf);
        self::assertResponseStatusCodeSame(204);
        $this->send('PUT', $path, [...self::PLAN, 'revision' => 1, 'odPressure' => 18], $csrf);
        self::assertResponseStatusCodeSame(409);
        $this->send('POST', $path.'/sign', ['revision' => 2], $csrf);
        self::assertResponseStatusCodeSame(204);
        $this->send('PUT', $path, [...self::PLAN, 'revision' => 3, 'odPressure' => 19], $csrf);
        self::assertResponseStatusCodeSame(409);
        $this->send('POST', $path.'/amendments', [...self::PLAN, 'odPressure' => 19, 'reason' => '   '], $csrf);
        self::assertResponseStatusCodeSame(422);
        $this->send('POST', $path.'/amendments', [...self::PLAN, 'odPressure' => 19, 'reason' => 'Transcription correction'], $csrf);
        self::assertResponseStatusCodeSame(201);
        $this->client->request('GET', '/api/patients/1');
        self::assertResponseIsSuccessful();
        $exam = $this->body()['exams'][0];
        self::assertSame('signed', $exam['status']);
        self::assertSame(14, $exam['measurements']['odPressure']);
        self::assertSame(19, $exam['amendments'][0]['measurements']['odPressure']);
        self::assertSame('Transcription correction', $exam['amendments'][0]['reason']);
        self::assertSame(['exam.created', 'exam.saved', 'exam.signed', 'exam.amended'], $this->db->fetchFirstColumn('SELECT event FROM exam_audit ORDER BY id'));
    }

    public function testSigningRollsBackWhenTheAuditWriteFails(): void
    {
        $csrf = $this->signIn('clinician@example.test');
        $this->send('POST', '/api/patients/1/exams', [], $csrf);
        self::assertResponseStatusCodeSame(201);
        $path = '/api/patients/1/exams/'.$this->body()['id'];
        $this->send('PUT', $path, [...self::PLAN, 'revision' => 1], $csrf);
        self::assertResponseStatusCodeSame(204);
        $this->db->executeStatement("ALTER TABLE exam_audit ADD CONSTRAINT test_audit_failure CHECK (event <> 'exam.signed')");
        try {
            $this->send('POST', $path.'/sign', ['revision' => 2], $csrf);
            self::assertResponseStatusCodeSame(500);
            $this->client->request('GET', '/api/patients/1');
            $exam = $this->body()['exams'][0];
            self::assertSame('draft', $exam['status']);
            self::assertSame(2, $exam['revision']);
            self::assertSame(['exam.created', 'exam.saved'], $this->db->fetchFirstColumn('SELECT event FROM exam_audit ORDER BY id'));
        } finally {
            $this->db->executeStatement('ALTER TABLE exam_audit DROP CONSTRAINT test_audit_failure');
        }
    }

    public function testPatientPaginationDoesNotIncludeAnotherCliniciansPatients(): void
    {
        for ($i = 3; $i <= 23; ++$i) {
            $this->patient('DEMO-'.$i, 'Taylor', 1);
        }
        $this->signIn('clinician@example.test');
        $this->client->request('GET', '/api/patients');
        self::assertResponseIsSuccessful();
        $first = $this->body();
        self::assertCount(20, $first['items']);
        $this->client->request('GET', '/api/patients?after='.$first['nextCursor']);
        $last = $this->body();
        self::assertSame([22, 23], array_column($last['items'], 'id'));
        self::assertNull($last['nextCursor']);
        $this->client->request('GET', '/api/patients?q=DEMO-2');
        self::assertSame([20, 21, 22, 23], array_column($this->body()['items'], 'id'));
    }

    private function signIn(string $email): string
    {
        $this->client->request('GET', '/api/session');
        self::assertResponseIsSuccessful();
        $this->send('POST', '/api/login', ['email' => $email, 'password' => $this->password, 'csrf' => $this->body()['csrf']]);
        self::assertResponseStatusCodeSame(204);
        $this->client->request('GET', '/api/session');
        self::assertSame($email === 'registrar@example.test' ? 'REGISTRAR' : 'CLINICIAN', $this->body()['staff']['role']);

        return $this->body()['csrf'];
    }

    /** @param array<string, mixed> $data */
    private function send(string $method, string $path, array $data, ?string $csrf = null): void
    {
        $this->client->jsonRequest($method, $path, $data, $csrf === null ? [] : ['HTTP_X_CSRF_TOKEN' => $csrf]);
    }

    /** @return array<string, mixed> */
    private function body(): array
    {
        $content = $this->client->getResponse()->getContent();
        self::assertIsString($content);
        $data = json_decode($content, true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($data);

        return $data;
    }

    private function staff(string $email, string $role, string $hash): void
    {
        $this->db->insert('staff', ['email' => $email, 'display_name' => $email, 'role' => $role, 'password_hash' => $hash]);
    }

    private function patient(string $mrn, string $name, int $clinician): void
    {
        $this->db->insert('patient', ['mrn' => $mrn, 'first_name' => $name, 'last_name' => 'Fixture', 'birth_date' => '1982-03-25', 'clinician_id' => $clinician]);
    }
}
