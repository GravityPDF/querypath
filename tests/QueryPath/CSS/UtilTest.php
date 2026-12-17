<?php

namespace QueryPathTests\CSS;

use QueryPath\CSS\DOMTraverser\Util;
use QueryPath\CSS\EventHandler;
use QueryPathTests\TestCase;

/**
 * @ingroup querypath_tests
 * @group   CSS
 */
class UtilTest extends TestCase
{

	public function testRemoveQuotes()
	{
		$this->assertEquals('foo', Util::removeQuotes('"foo"'));
		$this->assertEquals('foo', Util::removeQuotes("'foo'"));
		$this->assertEquals('"foo\'', Util::removeQuotes("\"foo'"));
		$this->assertEquals('f"o"o', Util::removeQuotes('f"o"o'));
	}

	public function testParseAnB()
	{
		// even
		$this->assertEquals([2, 0], Util::parseAnB('even'));
		// odd
		$this->assertEquals([2, 1], Util::parseAnB('odd'));
		// 5
		$this->assertEquals([0, 5], Util::parseAnB('5'));
		// +5
		$this->assertEquals([0, 5], Util::parseAnB('+5'));
		// n
		$this->assertEquals([1, 0], Util::parseAnB('n'));
		// 2n
		$this->assertEquals([2, 0], Util::parseAnB('2n'));
		// -234n
		$this->assertEquals([-234, 0], Util::parseAnB('-234n'));
		// -2n+1
		$this->assertEquals([-2, 1], Util::parseAnB('-2n+1'));
		// -2n + 1
		$this->assertEquals([-2, 1], Util::parseAnB(' -2n + 1   '));
		// +2n-1
		$this->assertEquals([2, -1], Util::parseAnB('2n-1'));
		$this->assertEquals([2, -1], Util::parseAnB('2n   -   1'));
		// -n + 3
		$this->assertEquals([-1, 3], Util::parseAnB('-n+3'));
		$this->assertEquals([1,  3], Util::parseAnB('n+3'));

		// Test invalid values
		$this->assertEquals([0, 0], Util::parseAnB('obviously + invalid'));
	}

	public function testMatchesAttributeValueEndsWith()
	{
		$this->assertTrue(Util::matchesAttributeValue('png', 'photo.png', EventHandler::ENDS_WITH));
		$this->assertTrue(Util::matchesAttributeValue('.png', 'photo.png', EventHandler::ENDS_WITH));
		$this->assertTrue(Util::matchesAttributeValue('photo.png', 'photo.png', EventHandler::ENDS_WITH));
		$this->assertTrue(Util::matchesAttributeValue('/index', '/docs/index', EventHandler::ENDS_WITH));
		$this->assertTrue(Util::matchesAttributeValue('(1)', 'copy (1)', EventHandler::ENDS_WITH));

		// The value is literal text, not a regular expression.
		$this->assertFalse(Util::matchesAttributeValue('.png', 'photoxpng', EventHandler::ENDS_WITH));
		$this->assertFalse(Util::matchesAttributeValue('a+', 'aaa', EventHandler::ENDS_WITH));
		$this->assertFalse(Util::matchesAttributeValue('png', 'photo.png.bak', EventHandler::ENDS_WITH));
		$this->assertFalse(Util::matchesAttributeValue('png', "photo.png\n", EventHandler::ENDS_WITH));
	}

	public function testMatchesAttributeValueContainsWord()
	{
		$this->assertTrue(Util::matchesAttributeValue('one', 'one', EventHandler::CONTAINS_WITH_SPACE));
		$this->assertTrue(Util::matchesAttributeValue('two', 'one two three', EventHandler::CONTAINS_WITH_SPACE));
		$this->assertTrue(Util::matchesAttributeValue('three', "one\ttwo\nthree", EventHandler::CONTAINS_WITH_SPACE));
		$this->assertTrue(Util::matchesAttributeValue('one', "one\ttwo", EventHandler::CONTAINS_WITH_SPACE));
		$this->assertTrue(Util::matchesAttributeValue('four', ' one   four ', EventHandler::CONTAINS_WITH_SPACE));

		$this->assertFalse(Util::matchesAttributeValue('three', 'one two', EventHandler::CONTAINS_WITH_SPACE));
		$this->assertFalse(Util::matchesAttributeValue('tw', 'one two', EventHandler::CONTAINS_WITH_SPACE));
		$this->assertFalse(Util::matchesAttributeValue('one two', 'one two', EventHandler::CONTAINS_WITH_SPACE));
		$this->assertFalse(Util::matchesAttributeValue('', 'one two', EventHandler::CONTAINS_WITH_SPACE));

		// CSS whitespace is space, tab, LF, FF and CR; a vertical tab is part of a word.
		$this->assertTrue(Util::matchesAttributeValue('two', "one\ftwo\rthree", EventHandler::CONTAINS_WITH_SPACE));
		$this->assertFalse(Util::matchesAttributeValue('two', "one\x0Btwo", EventHandler::CONTAINS_WITH_SPACE));
	}

	public function testMatchesAttributeValueIsExactlyComparesText()
	{
		$this->assertTrue(Util::matchesAttributeValue('1', '1', EventHandler::IS_EXACTLY));
		$this->assertTrue(Util::matchesAttributeValue(1, '1', EventHandler::IS_EXACTLY));
		$this->assertTrue(Util::matchesAttributeValue('1', 1, EventHandler::IS_EXACTLY));

		// PHP's == treats numeric strings as numbers; attribute values are text.
		foreach (['01', '1.0', '1e0', ' 1', '1 '] as $haystack) {
			$this->assertFalse(Util::matchesAttributeValue('1', $haystack, EventHandler::IS_EXACTLY), $haystack);
		}
		$this->assertFalse(Util::matchesAttributeValue('100', '1e2', EventHandler::IS_EXACTLY));
		$this->assertFalse(Util::matchesAttributeValue('0', '0.0', EventHandler::IS_EXACTLY));
	}

	public function testMatchesAttributeValueEmptySubstringMatchesNothing()
	{
		foreach ([EventHandler::BEGINS_WITH, EventHandler::ENDS_WITH, EventHandler::CONTAINS_IN_STRING] as $operation) {
			$this->assertFalse(Util::matchesAttributeValue('', 'photo.png', $operation));
			$this->assertFalse(Util::matchesAttributeValue('', '', $operation));
		}

		// = and |= still match an empty attribute value.
		$this->assertTrue(Util::matchesAttributeValue('', '', EventHandler::IS_EXACTLY));
		$this->assertTrue(Util::matchesAttributeValue('', '', EventHandler::CONTAINS_WITH_HYPHEN));
	}

	public function testMatchesAttributeValueHyphenPrefix()
	{
		$this->assertTrue(Util::matchesAttributeValue('en', 'en', EventHandler::CONTAINS_WITH_HYPHEN));
		$this->assertTrue(Util::matchesAttributeValue('en', 'en-US', EventHandler::CONTAINS_WITH_HYPHEN));
		$this->assertTrue(Util::matchesAttributeValue('en-US', 'en-US', EventHandler::CONTAINS_WITH_HYPHEN));
		$this->assertTrue(Util::matchesAttributeValue('zh-Hant', 'zh-Hant-TW', EventHandler::CONTAINS_WITH_HYPHEN));

		$this->assertFalse(Util::matchesAttributeValue('en', 'x-en', EventHandler::CONTAINS_WITH_HYPHEN));
		$this->assertFalse(Util::matchesAttributeValue('US', 'en-US', EventHandler::CONTAINS_WITH_HYPHEN));
		$this->assertFalse(Util::matchesAttributeValue('en', 'english', EventHandler::CONTAINS_WITH_HYPHEN));
	}

	public function testAttributeSelectorsThroughFind()
	{
		$html = '<!DOCTYPE html><html><body>'
			. '<img id="real" src="photo.png"><img id="fake" src="photoxpng">'
			. '<a href="/docs/index">d</a>'
			. '<p class="one two">t</p>'
			. '<span id="us" lang="en-US">e</span><span id="xen" lang="x-en">x</span>'
			. '</body></html>';

		$this->assertSame(['real'], $this->ids(html5qp($html, 'img[src$=".png"]')));
		$this->assertSame(1, html5qp($html, 'a[href$="/index"]')->count());
		$this->assertSame(1, html5qp($html, 'p[class~="two"]')->count());
		$this->assertSame(0, html5qp($html, 'p[class~="three"]')->count());
		$this->assertSame(['us'], $this->ids(html5qp($html, 'span[lang|="en"]')));
		$this->assertSame(['us'], $this->ids(html5qp($html, 'span[lang|="en-US"]')));
		$this->assertSame(0, html5qp($html, 'img[src$=""]')->count());
		$this->assertSame(0, html5qp($html, 'img[src^=""]')->count());
		$this->assertSame(0, html5qp($html, 'img[src*=""]')->count());

		$numbers = '<!DOCTYPE html><html><body>'
			. '<p id="one" data-n="1">a</p><p id="zero-one" data-n="01">b</p><p id="float" data-n="1.0">c</p>'
			. '</body></html>';
		$this->assertSame(['one'], $this->ids(html5qp($numbers, 'p[data-n="1"]')));
		$this->assertSame(['one'], $this->ids(html5qp($numbers, 'p[data-n=1]')));
		$this->assertSame(['zero-one'], $this->ids(html5qp($numbers, 'p[data-n="01"]')));
	}

	public function testLangPseudoClassThroughFind()
	{
		$html = '<!DOCTYPE html><html><body>'
			. '<p id="tw" lang="zh-Hant-TW">a</p>'
			. '<p id="us" lang="EN-us">b</p>'
			. '<p id="xen" lang="x-en">c</p>'
			. '</body></html>';

		// A hyphenated range matches longer tags too.
		$this->assertSame(['tw'], $this->ids(html5qp($html, 'p:lang(zh-Hant)')));
		$this->assertSame(['tw'], $this->ids(html5qp($html, 'p:lang(zh-Hant-TW)')));

		// Matching ignores ASCII case.
		$this->assertSame(['us'], $this->ids(html5qp($html, 'p:lang(en)')));
		$this->assertSame(['us'], $this->ids(html5qp($html, 'p:lang(en-US)')));

		// A later hyphen-separated part is not a match.
		$this->assertSame(0, html5qp($html, 'p:lang(us)')->count());
		$this->assertSame(0, html5qp($html, 'p:lang(zh-Han)')->count());
	}

	public function testLangPseudoClassIgnoresTheLocale()
	{
		$original = setlocale(LC_CTYPE, '0');
		if (setlocale(LC_CTYPE, 'tr_TR.ISO-8859-9', 'tr_TR.ISO8859-9', 'tr_TR.iso88599') === false) {
			$this->markTestSkipped('No Turkish ISO-8859-9 locale is installed.');
		}

		try {
			// Under a Turkish locale, PHP < 8.2's strtolower() lowercases "I" to a dotless "ı".
			$html = '<!DOCTYPE html><html><body><p id="in" lang="en-in">a</p></body></html>';
			$this->assertSame(['in'], $this->ids(html5qp($html, 'p:lang(en-IN)')));
		} finally {
			setlocale(LC_CTYPE, $original);
		}
	}

	private function ids($qp): array
	{
		$ids = [];
		foreach ($qp->get() as $node) {
			$ids[] = $node->getAttribute('id');
		}

		return $ids;
	}
}
