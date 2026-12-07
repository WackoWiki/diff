<?php

declare(strict_types=1);

namespace Diff\Tests;

use Diff\Diff;
use Diff\DiffFormatter;
use PHPUnit\Framework\TestCase;

final class DiffFormatterTest extends TestCase
{
	private DiffFormatter $formatter;

	protected function setUp(): void
	{
		$this->formatter = new DiffFormatter();
	}

	public function test_format_of_identical_inputs_is_empty(): void
	{
		$diff = new Diff(['a'], ['a']);
		$result = $this->formatter->format($diff);

		$this->assertSame('', $result);
	}

	public function test_identical_inputs_produce_empty_or_minimal_output(): void
	{
		$diff = new Diff(['only line'], ['only line']);
		$result = $this->formatter->format($diff);

		// Either empty or just a header; no a/c/d blocks expected
		$first_line = explode("\n", $result)[0];
		$this->assertStringNotContainsString('a', $first_line);
		$this->assertStringNotContainsString('c', $first_line);
		$this->assertStringNotContainsString('d', $first_line);
	}

	public function test_addition_renders_with_a_directive(): void
	{
		$diff = new Diff(['header'], ['header', 'added line']);
		$result = $this->formatter->format($diff);

		$this->assertSame("2a2\n", $result);
	}

	public function test_deletion_renders_with_d_directive(): void
	{
		$diff = new Diff(['header', 'removed'], ['header']);
		$result = $this->formatter->format($diff);

		$this->assertSame("2d2\n", $result);
	}

	public function test_change_renders_with_c_directive(): void
	{
		$diff = new Diff(['header', 'old'], ['header', 'new']);
		$result = $this->formatter->format($diff);

		$this->assertSame("2c2\n", $result);
	}

	public function test_block_header_single_line_addition(): void
	{
		// xbeg=1, xlen=0, ybeg=2, ylen=1 -> "1a2"
		$header = $this->formatter->_block_header(1, 0, 2, 1);

		$this->assertSame('1a2', $header);
	}

	public function test_block_header_multi_line_range(): void
	{
		// xbeg=1, xlen=3, ybeg=2, ylen=1 -> "1,3c2"
		$header = $this->formatter->_block_header(1, 3, 2, 1);

		$this->assertSame('1,3c2', $header);
	}

	public function test_block_header_deletion_pattern(): void
	{
		// xlen > 0 and ylen == 0 -> 'd'
		$header = $this->formatter->_block_header(5, 2, 0, 0);

		$this->assertStringContainsString('d', $header);
	}

	public function test_block_header_addition_pattern(): void
	{
		// xlen == 0 -> 'a'
		$header = $this->formatter->_block_header(3, 0, 4, 1);

		$this->assertStringContainsString('a', $header);
	}

	public function test_start_diff_enables_output_buffering(): void
	{
		$this->formatter->_start_diff();
		echo 'test output';

		$result = $this->formatter->_end_diff();

		$this->assertSame('test output', $result);
	}

	public function test_format_with_empty_edits(): void
	{
		// Force an empty edits case via reflection
		$diff = new Diff(['a'], ['a']);
		// Reset edits to empty
		$reflection = new \ReflectionProperty($diff, 'edits');
		$reflection->setValue($diff, []);

		$result = $this->formatter->format($diff);

		$this->assertSame('', $result);
	}

	public function test_format_result_ends_cleanly(): void
	{
		$diff = new Diff(['a', 'b'], ['a', 'b', 'c']);
		$result = $this->formatter->format($diff);

		// The result is a single directive line terminated by a newline.
		$this->assertSame("3a3\n", $result);
	}
}
