<?php

declare(strict_types=1);

namespace App\Http;

use App\Exam\ExamProblem;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final readonly class ApiResponses
{
    public function __construct(private LoggerInterface $logger)
    {
    }

    #[AsEventListener(priority: -16)]
    public function onException(ExceptionEvent $event): void
    {
        if (!str_starts_with($event->getRequest()->getPathInfo(), '/api/')) {
            return;
        }
        $error = $event->getThrowable();
        $status = $error instanceof HttpExceptionInterface ? $error->getStatusCode() : 500;
        $headers = $error instanceof HttpExceptionInterface ? $error->getHeaders() : [];
        $message = match (true) {
            $error instanceof ExamProblem => $error->getMessage(),
            $status === 403 => 'You do not have access to perform this action. Reload the page if your session changed.',
            $status === 404 => 'The requested record or route was not found.',
            $status === 405 => 'This method is not allowed for the requested route.',
            $status < 500 => 'The request could not be processed.',
            default => 'The chart service could not complete the request.',
        };
        if ($status >= 500) {
            $this->logger->error('The chart API request failed.', ['exceptionClass' => $error::class]);
        }

        $body = ['message' => $message];
        if ($error instanceof ExamProblem && $error->fields !== []) {
            $body['fields'] = $error->fields;
        }
        $event->setResponse(new JsonResponse($body, $status, $headers));
    }

    #[AsEventListener]
    public function onResponse(ResponseEvent $event): void
    {
        if (str_starts_with($event->getRequest()->getPathInfo(), '/api/')) {
            $event->getResponse()->headers->set('Cache-Control', 'private, no-store');
            $event->getResponse()->headers->set('X-Content-Type-Options', 'nosniff');
        }
    }
}
