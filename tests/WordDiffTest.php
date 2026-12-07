<?php

declare(strict_types=1);

namespace Diff\Tests;

use Diff\Diff;
use Diff\DiffFormatter;
use Diff\Side;
use PHPUnit\Framework\TestCase;

/**
 * Exercises the complete word level diff pipeline the way WackoWiki does:
 * split both texts into words, compute the diff, format it, decode the
 * directive line and replay it against both sides.
 */
final class WordDiffTest extends TestCase
{
	public function test_changed_word_is_marked_as_deleted_and_inserted(): void
	{
		$output = $this->word_diff('The quick brown fox', 'The slow brown fox');

		$this->assertSame('The **[DELETED]** quick  **[INSERTED]** slow brown fox', $output);
	}

	public function test_added_word_is_marked_as_inserted(): void
	{
		$output = $this->word_diff('The quick fox', 'The quick brown fox');

		$this->assertStringContainsString('**[INSERTED]**', $output);
		$this->assertStringNotContainsString('**[DELETED]**', $output);
	}

	public function test_removed_word_is_marked_as_deleted(): void
	{
		$output = $this->word_diff('The quick brown fox', 'The quick fox');

		$this->assertStringContainsString('**[DELETED]**', $output);
		$this->assertStringNotContainsString('**[INSERTED]**', $output);
	}

	public function test_identical_texts_produce_no_markers(): void
	{
		$output = $this->word_diff('The quick brown fox', 'The quick brown fox');

		$this->assertSame('The quick brown fox', $output);
	}

	public function test_words_containing_a_zero_are_preserved(): void
	{
		$output = $this->word_diff('version 1.0', 'version 2.0');

		$this->assertStringContainsString('1.0', $output);
		$this->assertStringContainsString('2.0', $output);
	}

	/**
	 * Runs the word level diff pipeline and returns the marked up text.
	 */
	private function word_diff(string $text_a, string $text_b): string
	{
		$side_a = new Side($text_a);
		$side_b = new Side($text_b);

		$body_a = '';
		$side_a->split_file_into_words($body_a);

		$body_b = '';
		$side_b->split_file_into_words($body_b);

		$diff = new Diff(explode("\n", $body_a), explode("\n", $body_b));

		$formatter = new DiffFormatter();
		$output = new Side($formatter->format($diff));

		$output_text = '';
		$count_total_right = $side_b->getposition();
		$side_a->init();
		$side_b->init();

		while (!$output->isend())
		{
			$output->skip_line();

			if (!$output->decode_directive_line())
			{
				continue;
			}

			$argument = $output->getargument();
			$letter = $output->getdirective();

			[$resync_left, $resync_right] = match ($letter)
			{
				'a' => [(int) $argument[0], (int) $argument[2] - 1],
				'd' => [(int) $argument[0] - 1, (int) $argument[2]],
				'c' => [(int) $argument[0] - 1, (int) $argument[2] - 1],
				default => throw new \LogicException('Unknown diff directive: ' . $letter),
			};

			$side_a->skip_until_ordinal($resync_left);
			$side_b->copy_until_ordinal($resync_right, $output_text);

			if ($letter === 'd' || $letter === 'c')
			{
				$side_a->copy_whitespace($output_text);
				$output_text .= '**[DELETED]** ';
				$side_a->copy_word($output_text);
				$side_a->copy_until_ordinal((int) $argument[1], $output_text);
			}

			if ($letter === 'a' || $letter === 'c')
			{
				$side_b->copy_whitespace($output_text);
				$output_text .= ' **[INSERTED]** ';
				$side_b->copy_word($output_text);
				$side_b->copy_until_ordinal((int) $argument[3], $output_text);
			}
		}

		$side_b->copy_until_ordinal($count_total_right, $output_text);

		return $output_text;
	}
}
