<?php

namespace App\Services\Forwarding;

/** FR04: a forward that was not put in the outbox; the message is for the user */
final class ForwardRefused extends \RuntimeException {}
