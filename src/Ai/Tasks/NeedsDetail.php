<?php

declare(strict_types=1);

namespace Tekkenking\Documan\Ai\Tasks;

/**
 * A task that reads small text, such as find() or readable(). When one is
 * asked for, the image is sent at ai.detail_send_size instead of
 * ai.send_size, since shrinking it can turn a B into an E.
 */
interface NeedsDetail
{
}
