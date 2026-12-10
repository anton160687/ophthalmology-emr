<?php

declare(strict_types=1);

namespace App\Http;

use App\Exam\ChartReader;
use App\Exam\ExamInput;
use App\Exam\ExamProblem;
use App\Exam\ExamWriter;
use App\Security\Staff;
use Symfony\Component\HttpFoundation\Exception\JsonException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final readonly class ChartController
{
    public function __construct(
        private ChartReader $reader,
        private ExamWriter $writer,
        private CsrfTokenManagerInterface $tokens,
    ) {
    }

    #[Route('/api/patients', methods: ['GET'])]
    public function patients(Request $request, #[CurrentUser] Staff $staff): JsonResponse
    {
        $query = trim($request->query->getString('q'));
        if (mb_strlen($query) > 80 || str_contains($query, "\0")) {
            throw new ExamProblem(422, 'Enter a search term of up to 80 characters.');
        }

        return new JsonResponse($this->reader->patients($staff, $query, self::cursor($request, 'after') ?? 0));
    }

    #[Route('/api/patients/{id<\d{1,9}>}', methods: ['GET'])]
    public function patient(Request $request, #[CurrentUser] Staff $staff, int $id): JsonResponse
    {
        return new JsonResponse($this->reader->chart($staff, $id, self::cursor($request, 'before')));
    }

    #[IsGranted('ROLE_CLINICIAN')]
    #[Route('/api/patients/{id<\d{1,9}>}/exams', methods: ['POST'])]
    public function start(Request $request, #[CurrentUser] Staff $staff, int $id): JsonResponse
    {
        $this->checkCsrf($request);

        return new JsonResponse(['id' => $this->writer->start($staff, $id)], 201);
    }

    #[IsGranted('ROLE_CLINICIAN')]
    #[Route('/api/patients/{id<\d{1,9}>}/exams/{exam<\d{1,9}>}', methods: ['PUT'])]
    public function save(Request $request, #[CurrentUser] Staff $staff, int $id, int $exam): Response
    {
        $input = $this->payload($request);
        $this->writer->save($staff, $id, $exam, ExamInput::revision($input), ExamInput::from($input));

        return new Response(null, 204);
    }

    #[IsGranted('ROLE_CLINICIAN')]
    #[Route('/api/patients/{id<\d{1,9}>}/exams/{exam<\d{1,9}>}/sign', methods: ['POST'])]
    public function sign(Request $request, #[CurrentUser] Staff $staff, int $id, int $exam): Response
    {
        $input = $this->payload($request);
        $this->writer->sign($staff, $id, $exam, ExamInput::revision($input));

        return new Response(null, 204);
    }

    #[IsGranted('ROLE_CLINICIAN')]
    #[Route('/api/patients/{id<\d{1,9}>}/exams/{exam<\d{1,9}>}/amendments', methods: ['POST'])]
    public function amend(Request $request, #[CurrentUser] Staff $staff, int $id, int $exam): JsonResponse
    {
        $id = $this->writer->amend($staff, $id, $exam, ExamInput::from($this->payload($request), true));

        return new JsonResponse(['id' => $id], 201);
    }

    private function checkCsrf(Request $request): void
    {
        if (!$this->tokens->isTokenValid(new CsrfToken('chart-write', $request->headers->get('X-CSRF-Token', '')))) {
            throw new AccessDeniedHttpException('Your write token is invalid. Reload the page before trying again.');
        }
    }

    /** @return array<mixed> */
    private function payload(Request $request): array
    {
        $this->checkCsrf($request);
        if ($request->getContentTypeFormat() !== 'json') {
            throw new ExamProblem(415, 'Use Content-Type: application/json.');
        }
        try {
            return $request->toArray();
        } catch (JsonException) {
            throw new ExamProblem(400, 'Send a valid JSON request body.');
        }
    }

    private static function cursor(Request $request, string $key): ?int
    {
        $cursor = $request->query->getString($key);
        if ($cursor === '') {
            return null;
        }
        if (!preg_match('/^[1-9]\d{0,8}$/D', $cursor)) {
            throw new ExamProblem(422, 'The pagination cursor is invalid.');
        }

        return (int) $cursor;
    }
}
