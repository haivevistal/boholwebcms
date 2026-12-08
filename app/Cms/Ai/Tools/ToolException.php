<?php
/**
 * BoholwebCMS — BoholwebAI
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Ai\Tools;

/** A problem the AI can fix (bad input, missing step). Its message goes back to the AI as the tool result. */
final class ToolException extends \RuntimeException
{
}
