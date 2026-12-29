<?php

namespace QueryPathTests\CSS;

use DOMDocument;
use DOMNode;
use QueryPath\CSS\DOMTraverser;
use QueryPath\CSS\DOMTraverser\PseudoClass;
use QueryPath\CSS\NotImplementedException;
use QueryPath\CSS\ParseException;
use QueryPathTests\TestCase;
use SplObjectStorage;

/**
 * @ingroup querypath_tests
 * @group   CSS
 */
class PseudoClassTest extends TestCase
{

	protected function doc($string, $tagname)
	{
		$doc = new DOMDocument('1.0');
		$doc->loadXML($string);
		$found = $doc->getElementsByTagName($tagname)->item(0);

		return [$found, $doc->documentElement];
	}

	public function testUnknownPseudoClass()
	{
		$this->expectException(ParseException::class);

		$xml = '<?xml version="1.0"?><root><foo>test</foo></root>';

		[$ele, $root] = $this->doc($xml, 'foo');
		$ps = new PseudoClass();

		$ps->elementMatches('TotallyFake', $ele, $root);
	}

	public function testLang()
	{
		$xml = '<?xml version="1.0"?><root><foo lang="en-US">test</foo></root>';

		[$ele, $root] = $this->doc($xml, 'foo');
		$ps = new PseudoClass();

		$ret = $ps->elementMatches('lang', $ele, $root, 'en-US');
		$this->assertTrue($ret);
		$ret = $ps->elementMatches('lang', $ele, $root, 'en');
		$this->assertTrue($ret);
		$ret = $ps->elementMatches('lang', $ele, $root, 'fr-FR');
		$this->assertFalse($ret);
		$ret = $ps->elementMatches('lang', $ele, $root, 'fr');
		$this->assertFalse($ret);


		// Check on ele that doesn't have lang.
		$ret = $ps->elementMatches('lang', $root, $root, 'fr');
		$this->assertFalse($ret);
	}

	public function testLangInheritedFromAncestors()
	{
		$xml = '<?xml version="1.0"?><root lang="en"><wrap lang="fr"><foo>t</foo></wrap><bar>t</bar></root>';
		$doc = new DOMDocument('1.0');
		$doc->loadXML($xml);
		$foo = $doc->getElementsByTagName('foo')->item(0);
		$bar = $doc->getElementsByTagName('bar')->item(0);
		$root = $doc->documentElement;
		$ps   = new PseudoClass();

		$this->assertTrue($ps->elementMatches('lang', $foo, $root, 'fr'));
		$this->assertFalse($ps->elementMatches('lang', $foo, $root, 'en'));

		$this->assertTrue($ps->elementMatches('lang', $bar, $root, 'en'));
		$this->assertFalse($ps->elementMatches('lang', $bar, $root, 'fr'));
	}

	public function testLangEmptyOnElementBlocksInheritance()
	{
		$xml = '<?xml version="1.0"?><root lang="en"><foo lang="">t</foo></root>';
		$doc = new DOMDocument('1.0');
		$doc->loadXML($xml);
		$foo  = $doc->getElementsByTagName('foo')->item(0);
		$root = $doc->documentElement;
		$ps   = new PseudoClass();

		$this->assertFalse($ps->elementMatches('lang', $foo, $root, 'en'));
	}

	public function testLangNS()
	{
		$xml = '<?xml version="1.0"?><root><foo xml:lang="en-US">test</foo></root>';

		[$ele, $root] = $this->doc($xml, 'foo');
		$ps = new PseudoClass();

		$ret = $ps->elementMatches('lang', $ele, $root, 'en-US');
		$this->assertTrue($ret);
		$ret = $ps->elementMatches('lang', $ele, $root, 'en');
		$this->assertTrue($ret);
		$ret = $ps->elementMatches('lang', $ele, $root, 'fr-FR');
		$this->assertFalse($ret);
		$ret = $ps->elementMatches('lang', $ele, $root, 'fr');
		$this->assertFalse($ret);


		// Check on ele that doesn't have lang.
		$ret = $ps->elementMatches('lang', $root, $root, 'fr');
		$this->assertFalse($ret);
	}

	public function testFormType()
	{
		$xml = '<?xml version="1.0"?><root><foo type="submit">test</foo></root>';

		[$ele, $root] = $this->doc($xml, 'foo');
		$ps = new PseudoClass();

		$ret = $ps->elementMatches('submit', $ele, $root);
		$this->assertTrue($ret);

		$ret = $ps->elementMatches('reset', $ele, $root);
		$this->assertFalse($ret);
	}

	public function testHasAttribute()
	{
		$xml = '<?xml version="1.0"?><root><foo enabled="enabled">test</foo></root>';

		[$ele, $root] = $this->doc($xml, 'foo');
		$ps = new PseudoClass();

		$ret = $ps->elementMatches('enabled', $ele, $root);
		$this->assertTrue($ret);
		$ret = $ps->elementMatches('disabled', $ele, $root);
		$this->assertFalse($ret);
	}

	public function testHeader()
	{
		$xml = '<?xml version="1.0"?><root><h1>TEST</h1><H6></H6><hi/><h12/><h1i/></root>';

		[$ele, $root] = $this->doc($xml, 'h1');
		$ps = new PseudoClass();

		$ret = $ps->elementMatches('header', $ele, $root);
		$this->assertTrue($ret);

		[$ele, $root] = $this->doc($xml, 'H6');
		$ret = $ps->elementMatches('header', $ele, $root);
		$this->assertTrue($ret);

		[$ele, $root] = $this->doc($xml, 'hi');
		$ret = $ps->elementMatches('header', $ele, $root);
		$this->assertFalse($ret);
		[$ele, $root] = $this->doc($xml, 'h1i');
		$ret = $ps->elementMatches('header', $ele, $root);
		$this->assertFalse($ret);
		[$ele, $root] = $this->doc($xml, 'h12');
		$ret = $ps->elementMatches('header', $ele, $root);
		$this->assertFalse($ret);
	}

	public function testContains()
	{
		$xml = '<?xml version="1.0"?><root><h>This is a test of :contains.</h></root>';

		[$ele, $root] = $this->doc($xml, 'h');
		$ps = new PseudoClass();

		$ret = $ps->elementMatches('contains', $ele, $root, 'test');
		$this->assertTrue($ret);

		$ret = $ps->elementMatches('contains', $ele, $root, 'is a test');
		$this->assertTrue($ret);

		$ret = $ps->elementMatches('contains', $ele, $root, 'This is a test of :contains.');
		$this->assertTrue($ret);

		$ret = $ps->elementMatches('contains', $ele, $root, 'Agent P, here is your mission.');
		$this->assertFalse($ret);

		$ret = $ps->elementMatches('contains', $ele, $root, "'Agent P, here is your mission.'");
		$this->assertFalse($ret);
	}

	public function testContainsExactly()
	{
		$xml = '<?xml version="1.0"?><root><h>This is a test of :contains-exactly.</h></root>';

		[$ele, $root] = $this->doc($xml, 'h');
		$ps = new PseudoClass();

		$ret = $ps->elementMatches('contains-exactly', $ele, $root, 'test');
		$this->assertFalse($ret);

		$ret = $ps->elementMatches('contains-exactly', $ele, $root, 'This is a test of :contains-exactly.');
		$this->assertTrue($ret);

		$ret = $ps->elementMatches('contains-exactly', $ele, $root, 'Agent P, here is your mission.');
		$this->assertFalse($ret);

		$ret = $ps->elementMatches('contains-exactly', $ele, $root, '"Agent P, here is your mission."');
		$this->assertFalse($ret);
	}

	public function testHas()
	{
		$xml = '<?xml version="1.0"?><root><button disabled="disabled"/></root>';

		[$ele, $root] = $this->doc($xml, 'button');
		$ps = new PseudoClass();

		// Example from CSS 4 spec
		$ret = $ps->elementMatches('matches', $ele, $root, '[disabled]');
		$this->assertTrue($ret);

		// Regression for Issue #84:
		$xml = '<?xml version="1.0"?><root><a/><a/><a src="/foo/bar"/><b src="http://example.com/foo/bar"/></root>';

		[$ele, $root] = $this->doc($xml, 'root');
		$nl = $ele->childNodes;
		$ps = new PseudoClass();

		$i = 0;
		foreach ($nl as $n) {
			$ret = $ps->elementMatches('matches', $n, $root, '[src^="/foo/"]');
			if ($ret) {
				++$i;
			}
		}
		$this->assertEquals(1, $i);
	}

	public function testHasMatchesRelatedElementsNotTheElementItself()
	{
		$xml = '<?xml version="1.0"?><root><ul><li><b/></li></ul><p/></root>';
		[$ele, $root] = $this->doc($xml, 'ul');
		$ps = new PseudoClass();

		$this->assertTrue($ps->elementMatches('has', $ele, $root, 'li'));
		$this->assertTrue($ps->elementMatches('has', $ele, $root, 'b'));
		$this->assertTrue($ps->elementMatches('has', $ele, $root, '> li'));
		$this->assertFalse($ps->elementMatches('has', $ele, $root, '> b'));
		$this->assertTrue($ps->elementMatches('has', $ele, $root, '+ p'));
		$this->assertTrue($ps->elementMatches('has', $ele, $root, '~ p'));
		$this->assertFalse($ps->elementMatches('has', $ele, $root, 'ul'));
		$this->assertFalse($ps->elementMatches('has', $ele, $root, 'p'));

		$this->assertTrue($ps->elementMatches('matches', $ele, $root, 'ul'));
		$this->assertFalse($ps->elementMatches('matches', $ele, $root, 'li'));
		$this->assertFalse($ps->elementMatches('not', $ele, $root, 'ul'));
		$this->assertTrue($ps->elementMatches('not', $ele, $root, 'li'));
	}

	public function testParent()
	{
		$ps = new PseudoClass();

		$xml = '<?xml version="1.0"?><root><p/></root>';
		[$ele, $root] = $this->doc($xml, 'p');
		$ret = $ps->elementMatches('parent', $ele, $root);
		$this->assertFalse($ret);

		$xml = '<?xml version="1.0"?><root><p></p>></root>';
		[$ele, $root] = $this->doc($xml, 'p');
		$ret = $ps->elementMatches('parent', $ele, $root);
		$this->assertFalse($ret);

		$xml = '<?xml version="1.0"?><root><p>TEST</p></root>';
		[$ele, $root] = $this->doc($xml, 'p');
		$ret = $ps->elementMatches('parent', $ele, $root);
		$this->assertTrue($ret);

		$xml = '<?xml version="1.0"?><root><p><q/></p></root>';
		[$ele, $root] = $this->doc($xml, 'p');
		$ret = $ps->elementMatches('parent', $ele, $root);
		$this->assertTrue($ret);
	}

	/**
	 * The jQuery positional pseudo-classes index the matched set, not a node's
	 * siblings, so PseudoClass cannot answer them for a node in isolation.
	 *
	 * @dataProvider positionalPseudoClassProvider
	 *
	 * @param string $name
	 * @param mixed  $value
	 */
	public function testPositionalPseudoClassesAreNotNodePredicates($name, $value)
	{
		$this->expectException(NotImplementedException::class);

		$xml = '<?xml version="1.0"?><root><p><q/></p><a></a><b/></root>';

		[$ele, $root] = $this->doc($xml, 'q');
		$ps = new PseudoClass();

		$ps->elementMatches($name, $ele, $root, $value);
	}

	public function positionalPseudoClassProvider(): array
	{
		return [
			['first', null],
			['last', null],
			['even', null],
			['odd', null],
			['eq', '1'],
			['nth', '1'],
			['lt', '2'],
			['gt', '2'],
		];
	}

	public function testNot()
	{
		$xml = '<?xml version="1.0"?><root><button/></root>';

		[$ele, $root] = $this->doc($xml, 'button');
		$ps = new PseudoClass();

		// Example from CSS 4 spec
		$ret = $ps->elementMatches('not', $ele, $root, '[disabled]');
		$this->assertTrue($ret);

		$xml = '<?xml version="1.0"?><root><b/><b/><c/><b/></root>';
		[$ele, $root] = $this->doc($xml, 'root');
		$nl = $ele->childNodes;

		$i = 0;
		foreach ($nl as $n) {
			$ret = $ps->elementMatches('not', $n, $root, 'c');
			if ($ret) {
				++$i;
			}
		}
		$this->assertEquals(3, $i);
	}

	public function testEmpty()
	{
		$xml = '<?xml version="1.0"?><root><foo lang="en-US">test</foo><bar/><baz></baz></root>';

		[$ele, $root] = $this->doc($xml, 'foo');
		$ps = new PseudoClass();

		$ret = $ps->elementMatches('empty', $ele, $root);
		$this->assertFalse($ret);

		[$ele, $root] = $this->doc($xml, 'bar');
		$ret = $ps->elementMatches('empty', $ele, $root);
		$this->assertTrue($ret);

		[$ele, $root] = $this->doc($xml, 'baz');
		$ret = $ps->elementMatches('empty', $ele, $root);
		$this->assertTrue($ret);
	}

	public function testOnlyChild()
	{
		$xml = '<?xml version="1.0"?><root><foo>test<a/></foo><b><c/></b></root>';
		$ps  = new PseudoClass();

		[$ele, $root] = $this->doc($xml, 'foo');
		$ret = $ps->elementMatches('only-child', $ele, $root);
		$this->assertFalse($ret);

		[$ele, $root] = $this->doc($xml, 'a');
		$ret = $ps->elementMatches('only-child', $ele, $root);
		$this->assertTrue($ret);

		[$ele, $root] = $this->doc($xml, 'c');
		$ret = $ps->elementMatches('only-child', $ele, $root);
		$this->assertTrue($ret);
	}

	public function testLastOfType()
	{
		$xml = '<?xml version="1.0"?><root><one><a/><b/><c/></one><two><d/><d/><b/></two></root>';
		$ps  = new PseudoClass();

		[$ele, $root] = $this->doc($xml, 'a');
		$ret = $ps->elementMatches('last-of-type', $ele, $root);
		$this->assertTrue($ret);

		[$ele, $root] = $this->doc($xml, 'a');
		$nl = $root->getElementsByTagName('d');

		$ret = $ps->elementMatches('last-of-type', $nl->item(0), $root);
		$this->assertFalse($ret);

		$ret = $ps->elementMatches('last-of-type', $nl->item(1), $root);
		$this->assertTrue($ret);
	}

	public function testFirstOftype()
	{
		$xml = '<?xml version="1.0"?><root><one><a/><b/><c/></one><two><d/><d/><b/></two></root>';
		$ps  = new PseudoClass();

		[$ele, $root] = $this->doc($xml, 'a');
		$ret = $ps->elementMatches('first-of-type', $ele, $root);
		$this->assertTrue($ret);

		[$ele, $root] = $this->doc($xml, 'a');
		$nl = $root->getElementsByTagName('d');

		$ret = $ps->elementMatches('first-of-type', $nl->item(0), $root);
		$this->assertTrue($ret);

		$ret = $ps->elementMatches('first-of-type', $nl->item(1), $root);
		$this->assertFalse($ret);
	}

	public function testOnlyOfType()
	{
		$xml = '<?xml version="1.0"?><root><one><a/><b/><c/></one><two><d/><d/><b/></two></root>';
		$ps  = new PseudoClass();

		[$ele, $root] = $this->doc($xml, 'a');
		$ret = $ps->elementMatches('only-of-type', $ele, $root);
		$this->assertTrue($ret);

		[$ele, $root] = $this->doc($xml, 'a');
		$nl = $root->getElementsByTagName('d');

		$ret = $ps->elementMatches('only-of-type', $nl->item(0), $root);
		$this->assertFalse($ret);

		$ret = $ps->elementMatches('only-of-type', $nl->item(1), $root);
		$this->assertFalse($ret);
	}

	public function testNthLastChild()
	{
		$xml = '<?xml version="1.0"?><root>';
		$xml .= str_repeat('<a/><b/><c/><d/>', 5);
		$xml .= '</root>';

		$ps = new PseudoClass();
		[$ele, $root] = $this->doc($xml, 'root');
		$nl = $root->childNodes;

		// 2n + 1 -- Every odd row, from the last element.
		$i       = 0;
		$expects = ['b', 'd'];
		$j       = 0;
		foreach ($nl as $n) {
			$res = $ps->elementMatches('nth-last-child', $n, $root, '2n+1');
			if ($res) {
				++$i;
				$name = $n->tagName;
				$this->assertContains($name, $expects, sprintf('Expected b or d, got %s in slot %s', $name, ++$j));
			}
		}
		$this->assertEquals(10, $i, '2n+1 is ten items.');

		// 3 (0n+3) -- third from the end (b).
		$i = 0;
		foreach ($nl as $n) {
			$res = $ps->elementMatches('nth-last-child', $n, $root, '3');
			if ($res) {
				++$i;
				$this->assertEquals('b', $n->tagName);
			}
		}
		$this->assertEquals(1, $i);

		// -n+3: Last three elements.
		$i = 0;
		foreach ($nl as $n) {
			$res = $ps->elementMatches('nth-last-child', $n, $root, '-n+3');
			if ($res) {
				++$i;
			}
		}
		$this->assertEquals(3, $i);
	}

	public function nthChildProvider(): array
	{
		return [
			['2n+1',  10, ['a', 'c']], // Every odd row
			['odd',   10, ['a', 'c']], // Every odd row
			['2n',    10, ['b', 'd']], // Every even row
			['even',  10, ['b', 'd']], // Even (2n)
			['4n-1',  5,  'c'       ], // 4n - 1 == 4n + 3
			['6n-1',  3,  null      ], // 6n - 1
			['26n-1', 0,  null      ], // 26n - 1
			['0n+0',  0,  null      ], // 0n + 0 -- spec says this is always FALSE
			['3',     1,  'c'       ], // 3 (0n+3)
			['-n+3',  3,  null      ], // -n+3: First three elements
			['n+3',   18, null      ], // third+ elements
			['2n+4',  9,  ['d', 'b']], // fourth+ even elements
			['6n+30', 0,  null      ], // 6n + 30. These should always fail to match
		];
	}

	/**
	 * @dataProvider nthChildProvider
	 */
	public function testNthChild($pattern, $matchesCount, $matchTag)
	{
		$xml = '<?xml version="1.0"?><root>';
		$xml .= str_repeat('<a/><b/><c/><d/>', 5);
		$xml .= '</root>';

		$ps = new PseudoClass();
		[$ele, $root] = $this->doc($xml, 'root');
		$nl = $root->childNodes;

		$i = 0;
		$j = 0;
		foreach ($nl as $n) {
			$res = $ps->elementMatches('nth-child', $n, $root, $pattern);
			if ($res) {
				++$i;
				$name = $n->tagName;
				if (is_string($matchTag)) {
					$this->assertEquals($matchTag, $name, 'Invalid tagName match');
				} elseif (is_array($matchTag)) {
					$this->assertContains(
						$name,
						$matchTag,
						'Expected only ['.implode(', ', $matchTag).'] tags, got '.$name.' in slot '.++$j
					);
				}
			}
		}
		$this->assertEquals($matchesCount, $i, 'Invalid matches count');
	}

	public function testNthOfTypeChild()
	{
		$xml = '<?xml version="1.0"?><root>';
		$xml .= str_repeat('<a/><a/><a/><a/>', 5);
		$xml .= '</root>';

		$ps = new PseudoClass();
		[$ele, $root] = $this->doc($xml, 'root');
		$nl = $root->childNodes;

		// Odd
		$i = 0;
		foreach ($nl as $n) {
			$res = $ps->elementMatches('nth-of-type', $n, $root, '2n+1');
			if ($res) {
				++$i;
				$name = $n->tagName;
				$this->assertEquals('a', $name);
			}
		}
		$this->assertEquals(10, $i, 'Ten odds.');

		// Fun with ambiguous pseudoclasses:
		// This emulates the selector 'root > :nth-of-type(2n+1)'
		$xml = '<?xml version="1.0"?><root>';
		$xml .= '<a/><b/><c/><a/><a/><a/>';
		$xml .= '</root>';

		[$ele, $root] = $this->doc($xml, 'root');
		$nl = $root->childNodes;

		// Odd
		$i = 0;
		foreach ($nl as $n) {
			$res = $ps->elementMatches('nth-of-type', $n, $root, '2n+1');
			if ($res) {
				++$i;
				$name = $n->tagName;
			}
		}
		// THis should be: 2 x a + 1 x b + 1 x c = 4
		$this->assertEquals(4, $i, 'Four odds.');
	}

	public function testNthLastOfTypeChild()
	{
		$xml = '<?xml version="1.0"?><root>';
		$xml .= '<a/><a/><OOPS/><a/><a/>';
		$xml .= '</root>';

		$ps = new PseudoClass();
		[$ele, $root] = $this->doc($xml, 'root');
		$nl = $root->childNodes;

		// Third from beginning is second from last.
		$third = $nl->item(2);
		$res   = $ps->elementMatches('nth-last-of-type', $third, $root, '3');
		$this->assertFalse($res);

		$first = $nl->item(0);
		$res   = $ps->elementMatches('nth-last-of-type', $first, $root, '3');
		$this->assertFalse($res);

		$last = $nl->item(3);
		$res  = $ps->elementMatches('nth-last-of-type', $last, $root, '3');
		$this->assertFalse($res);

		// Second from start is 3rd from last
		$second = $nl->item(1);
		$res    = $ps->elementMatches('nth-last-of-type', $second, $root, '3');
		$this->assertTrue($res);
	}

	public function testLink()
	{
		$ps  = new PseudoClass();
		$xml = '<?xml version="1.0"?><root><a href="foo"><b hreff="bar">test</b></a><c/></root>';

		[$ele, $root] = $this->doc($xml, 'c');
		$ret = $ps->elementMatches('link', $ele, $root);
		$this->assertFalse($ret);

		[$ele, $root] = $this->doc($xml, 'a');
		$ret = $ps->elementMatches('link', $ele, $root);
		$this->assertTrue($ret);

		[$ele, $root] = $this->doc($xml, 'b');
		$ret = $ps->elementMatches('link', $ele, $root);
		$this->assertFalse($ret);
	}

	public function testRoot()
	{
		$ps  = new PseudoClass();
		$xml = '<?xml version="1.0"?><root><p><q/></p><a></a><b/></root>';

		[$ele, $root] = $this->doc($xml, 'q');
		$ret = $ps->elementMatches('root', $ele, $root);
		$this->assertFalse($ret);

		[$ele, $root] = $this->doc($xml, 'root');
		$ret = $ps->elementMatches('root', $ele, $root);
		$this->assertTrue($ret);
	}

	/* Deprecated and removed.
	public function testXRoot() {
	}
	public function testXReset() {
	}
	 */
	public function testAnyLink()
	{
		$ps  = new PseudoClass();
		$xml = '<?xml version="1.0"?><root><a href="foo"><b hreff="bar">test</b></a><c/><d src="foo"/></root>';

		[$ele, $root] = $this->doc($xml, 'c');
		$ret = $ps->elementMatches('any-link', $ele, $root);
		$this->assertFalse($ret);

		[$ele, $root] = $this->doc($xml, 'a');
		$ret = $ps->elementMatches('any-link', $ele, $root);
		$this->assertTrue($ret);

		[$ele, $root] = $this->doc($xml, 'd');
		$ret = $ps->elementMatches('any-link', $ele, $root);
		$this->assertTrue($ret);

		[$ele, $root] = $this->doc($xml, 'b');
		$ret = $ps->elementMatches('any-link', $ele, $root);
		$this->assertFalse($ret);
	}

	public function testLocalLink()
	{
		$ps  = new PseudoClass();
		$xml = '<?xml version="1.0"?><root><a href="foo"><b href="http://example.com/bar">test</b></a><c/><d href="file://foo"/></root>';

		[$ele, $root] = $this->doc($xml, 'c');
		$ret = $ps->elementMatches('local-link', $ele, $root);
		$this->assertFalse($ret);

		[$ele, $root] = $this->doc($xml, 'a');
		$ret = $ps->elementMatches('local-link', $ele, $root);
		$this->assertTrue($ret);

		[$ele, $root] = $this->doc($xml, 'd');
		$ret = $ps->elementMatches('local-link', $ele, $root);
		$this->assertTrue($ret);

		[$ele, $root] = $this->doc($xml, 'b');
		$ret = $ps->elementMatches('local-link', $ele, $root);
		$this->assertFalse($ret);
	}

	public function testScope()
	{
		$ps  = new PseudoClass();
		$xml = '<?xml version="1.0"?><root><a href="foo"><b>test</b></a></root>';

		[$ele, $root] = $this->doc($xml, 'a');
		$node = $ele->childNodes->item(0);
		$ret  = $ps->elementMatches('scope', $node, $ele);
		$this->assertFalse($ret);
	}

	/**
	 * A PseudoClass that counts how many sibling lists it indexes.
	 */
	protected function countingPseudoClass(): PseudoClass
	{
		return new class extends PseudoClass {
			public $indexed = 0;

			protected function indexSiblings(DOMNode $parent, SplObjectStorage $positions): void
			{
				++$this->indexed;
				parent::indexSiblings($parent, $positions);
			}
		};
	}

	public function testNthChildIndexesEachSiblingListOncePerQuery()
	{
		$xml = '<?xml version="1.0"?><root>' . str_repeat('<a/><b/>', 50) . '</root>';
		[$ele, $root] = $this->doc($xml, 'root');

		$ps = $this->countingPseudoClass();
		$ps->beginQuery();
		$matches = 0;
		foreach (['nth-child', 'nth-last-child', 'nth-of-type', 'nth-last-of-type'] as $name) {
			foreach ($root->childNodes as $n) {
				$matches += (int) $ps->elementMatches($name, $n, $root, 'odd');
			}
		}
		$ps->endQuery();

		$this->assertSame(1, $ps->indexed);
		$this->assertSame(200, $matches);
	}

	public function testNestedQueriesShareTheSiblingIndex()
	{
		$xml = '<?xml version="1.0"?><root>' . str_repeat('<a/><b/>', 50) . '</root>';
		[$ele, $root] = $this->doc($xml, 'root');

		$splos = new SplObjectStorage();
		$splos->offsetSet($root);

		$ps        = $this->countingPseudoClass();
		$traverser = new DOMTraverser($splos, false, null, $ps);

		$this->assertCount(50, $traverser->find('b:not(:nth-child(odd))')->matches());
		$this->assertSame(1, $ps->indexed);
	}

	/**
	 * :has() runs a query per element, and per later sibling, which must all reuse one index.
	 *
	 * @testWith ["a:has(+ b:nth-child(even))", 50]
	 *           ["a:has(~ b:nth-last-child(1))", 50]
	 *           ["root:has(> b:nth-of-type(50))", 1]
	 */
	public function testHasQueriesShareTheSiblingIndex($selector, $count)
	{
		$xml = '<?xml version="1.0"?><root>' . str_repeat('<a/><b/>', 50) . '</root>';
		[$ele, $root] = $this->doc($xml, 'root');

		$splos = new SplObjectStorage();
		$splos->offsetSet($root);

		$ps        = $this->countingPseudoClass();
		$traverser = new DOMTraverser($splos, false, null, $ps);

		$this->assertCount($count, $traverser->find($selector)->matches());
		$this->assertSame(1, $ps->indexed);
	}

	public function testNthChildDoesNotReusePositionsFromAnEarlierQuery()
	{
		$xml = '<?xml version="1.0"?><root><a/><b/><c/></root>';
		[$a, $root] = $this->doc($xml, 'a');
		$b = $a->nextSibling;

		$ps = new PseudoClass();
		$ps->beginQuery();
		$this->assertTrue($ps->elementMatches('nth-child', $b, $root, '2'));
		$this->assertTrue($ps->elementMatches('nth-last-child', $b, $root, '2'));
		$ps->endQuery();

		$root->removeChild($a);

		$ps->beginQuery();
		$this->assertTrue($ps->elementMatches('nth-child', $b, $root, '1'));
		$this->assertFalse($ps->elementMatches('nth-child', $b, $root, '2'));

		// Ending a nested query keeps the outer query's positions...
		$ps->beginQuery();
		$ps->endQuery();
		$root->insertBefore($root->ownerDocument->createElement('y'), $b);
		$this->assertTrue($ps->elementMatches('nth-child', $b, $root, '1'));

		// ...and ending the outermost one forgets them.
		$ps->endQuery();
		$ps->beginQuery();
		$this->assertTrue($ps->elementMatches('nth-child', $b, $root, '2'));
		$ps->endQuery();
		$root->removeChild($b->previousSibling);

		// And without a query in progress, positions are not remembered at all.
		$root->insertBefore($root->ownerDocument->createElement('z'), $b);
		$this->assertTrue($ps->elementMatches('nth-child', $b, $root, '2'));
		$this->assertTrue($ps->elementMatches('nth-last-child', $b, $root, '2'));
	}
}
