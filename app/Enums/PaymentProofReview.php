<?php

namespace App\Enums;

enum PaymentProofReview: string
{
    case Queued = 'queued';
    case Matched = 'matched';
    case AmountMismatch = 'amount_mismatch';
    case NotTransfer = 'not_transfer';
    case ManualReview = 'manual_review';
}
