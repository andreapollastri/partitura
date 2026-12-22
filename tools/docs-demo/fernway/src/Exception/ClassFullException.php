<?php

namespace App\Exception;

use App\Entity\ClassSession;
use Psr\Log\LogLevel;
use Symfony\Component\HttpKernel\Attribute\WithLogLevel;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/** An error in the log and not a notice: a page should not have offered the class. */
#[WithLogLevel(LogLevel::ERROR)]
final class ClassFullException extends ConflictHttpException
{
    public static function for(ClassSession $session, int $booked): self
    {
        return new self(\sprintf('Class session %d is full (%d/%d).', $session->id, $booked, $session->capacity));
    }
}
