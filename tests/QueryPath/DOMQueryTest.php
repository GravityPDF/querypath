<?php

namespace QueryPathTests;

/** @addtogroup querypath_tests Tests
 * Unit tests and regression tests for DOMQuery.
 */

use DOMDocument;
use DOMElement;
use DOMNode;
use Masterminds\HTML5;
use QueryPath\Exception;
use QueryPath\IOException;
use QueryPath\Options;
use QueryPath\ParseException;
use QueryPath\QueryPath;
use QueryPath\DOMQuery;
use RuntimeException;
use SplDoublyLinkedList;
use stdClass;

define('DATA_FILE', __DIR__ . '/../data.xml');
define('DATA_HTML_FILE', __DIR__ . '/../data.html');
define('NO_WRITE_FILE', __DIR__ . '/../no-write.xml');
define('MEDIUM_FILE', __DIR__ . '/../amplify.xml');
define('HTML_IN_XML_FILE', __DIR__ . '/../html.xml');

/**
 * Tests for DOM Query. Primarily, this is focused on the DomQueryImpl
 * class which is exposed through the DomQuery interface and the dq()
 * factory function.
 *
 * @ingroup querypath_tests
 */
class DOMQueryTest extends TestCase
{

	/**
	 * @group basic
	 */
	public function testDOMQueryConstructors()
	{

		// From XML file
		$file = DATA_FILE;
		$qp   = qp($file);
		$this->assertEquals(1, count($qp->get()));
		$this->assertTrue($qp->get(0) instanceof DOMNode);

		// From XML file with context
		$cxt = stream_context_create();
		$qp  = qp($file, null, ['context' => $cxt]);
		$this->assertEquals(1, count($qp->get()));
		$this->assertTrue($qp->get(0) instanceof DOMNode);

		// From XML string
		$str = '<?xml version="1.0" ?><root><inner/></root>';
		$qp  = qp($str);
		$this->assertEquals(1, count($qp->get()));
		$this->assertTrue($qp->get(0) instanceof DOMNode);

		// From SimpleXML
		$str = '<?xml version="1.0" ?><root><inner/></root>';
		$qp  = qp(simplexml_load_string($str));
		$this->assertEquals(1, count($qp->get()));
		$this->assertTrue($qp->get(0) instanceof DOMNode);

		// Test from DOMDocument
		$doc = new DOMDocument();
		$doc->loadXML($str);
		$qp = qp($doc);
		$this->assertEquals(1, count($qp->get()));
		$this->assertTrue($qp->get(0) instanceof DOMNode);

		// Now with a selector:
		$qp = qp($file, '#head');
		$this->assertEquals(1, count($qp->get()));
		$this->assertEquals($qp->get(0)->tagName, 'head');

		// Test HTML:
		$htmlFile = DATA_HTML_FILE;
		$qp       = qp($htmlFile);
		$this->assertEquals(1, count($qp->get()));
		$this->assertTrue($qp->get(0) instanceof DOMNode);

		// Test with another DOMQuery.
		$qp = qp($qp);
		$this->assertEquals(1, count($qp->get()));
		$this->assertTrue($qp->get(0) instanceof DOMNode);

		// Test from array of DOMNodes
		$array = $qp->get();
		$qp    = qp($array);
		$this->assertEquals(1, count($qp->get()));
		$this->assertTrue($qp->get(0) instanceof DOMNode);
	}

	/**
	 * Test alternate constructors.
	 *
	 * @group basic
	 */
	public function testDOMQueryHtmlConstructors()
	{
		$qp = htmlqp(QueryPath::HTML_STUB);
		$this->assertEquals(1, count($qp->get()));
		$this->assertTrue($qp->get(0) instanceof DOMNode);

		// Bad BR tag.
		$borken = '<html><head></head><body><br></body></html>';
		$qp     = htmlqp($borken);
		$this->assertEquals(1, count($qp->get()));
		$this->assertTrue($qp->get(0) instanceof DOMNode);

		// XHTML Faker
		$borken = '<?xml version="1.0"?><html><head></head><body><br></body></html>';
		$qp     = htmlqp($borken);
		$this->assertEquals(1, count($qp->get()));
		$this->assertTrue($qp->get(0) instanceof DOMNode);

		// HTML in a file that looks like XML.
		$qp = htmlqp(HTML_IN_XML_FILE);
		$this->assertEquals(1, count($qp->get()));
		$this->assertTrue($qp->get(0) instanceof DOMNode);

		// HTML5
		$html5 = new HTML5();
		$dom   = $html5->loadHTML(QueryPath::HTML_STUB);
		qp($dom, 'html');

		// Stripping #13 (CR) from HTML.
		$borken = '<html><head></head><body><p>' . chr(13) . '</p><div id="after"/></body></html>';
		$this->assertFalse(strpos(htmlqp($borken)->html(), '&#13;'), 'Test that CRs are not encoded.');

		// Regression for #58: Make sure we aren't getting &#10; encoded.
		$borken = '<html><head><style>
        .BlueText {
          color:red;
        }</style><body></body></html>';

		$this->assertFalse(strpos(htmlqp($borken)->html(), '&#10;'), 'Test that LF is not encoded.');

		// Low ASCII in a file
		$borken = '<html><head></head><body><p>' . chr(27) . '</p><div id="after"/></body></html>';
		$this->assertEquals(1, htmlqp($borken, '#after')->count());
	}

	/*public function testForTests()
	{
		$qp_methods = get_class_methods(DOMQuery::class);
		$test_methods = get_class_methods(DOMQueryTest::class);

		$ignore = ['__construct', '__call', '__clone', 'get', 'getOptions', 'setMatches', 'toArray', 'getIterator'];

		$test_methods = array_map('strtolower', $test_methods);

		foreach ($qp_methods as $q) {
			if (in_array($q, $ignore)) {
				continue;
			}
			$this->assertTrue(in_array(strtolower('test' . $q), $test_methods), $q . ' does not have a test method.');
		}
	}*/

	public function testHtml5()
	{
		$file = DATA_FILE;
		$qp   = qp($file, 'unary');
		$html = '<b>test</b>';
		$this->assertEquals($html, $qp->html5($html)->find('b')->html5());

		$html = '<html><head><title>foo</title></head><body>bar</body></html>';
		// We expect a DocType to be prepended:
		$this->assertEquals('<!DOCTYPE', substr(qp($html)->html5(), 0, 9));

		// Check that HTML is not added to empty finds. Note the # is for a special
		// case.
		$this->assertEquals('', qp($html, '#nonexistant')->html5('<p>Hello</p>')->html5());
		$this->assertEquals('', qp($html, 'nonexistant')->html5('<p>Hello</p>')->html5());

		// We expect NULL if the document is empty.
		$this->assertNull(qp()->html5());

		// Non-DOMNodes should not be rendered:
		$fn = 'mapCallbackFunction';
		$this->assertNull(qp($file, 'li')->map([$this, $fn])->html5());

		// Check html5() getter works correctly
		$this->assertSame('<span>Content</span>', qp('<span>Content</span>')->find('span')->html5());

		// Check html5() gets the first match only
		$this->assertSame('<td>Foo</td>', qp(DATA_HTML_FILE, 'td')->html5());

		// Check html5() setter works correctly
		$this->assertSame('', qp('<span>Content</span>')->html5('')->innerHTML5());

		// Check html5() setter works on all matches
		$this->assertSame('
    <tr>
        <td>FooBar</td>
    </tr>
    <tr>
        <td>FooBar</td>
    </tr>
', qp(DATA_HTML_FILE, 'td')->html5('FooBar')->parent('table')->innerHTML5());
	}

	public function testInnerHtml5()
	{
		$doc = qp(DATA_HTML_FILE);
		$this->assertEquals('1', $doc->find('input')->attr('min'));
	}

	public function testOptionXMLEncoding()
	{
		$xml       = qp(null, null, ['encoding' => 'iso-8859-1'])->append('<test/>')->xml();
		$iso_found = preg_match('/iso-8859-1/', $xml) == 1;

		$this->assertTrue($iso_found, 'Encoding should be iso-8859-1 in ' . $xml . 'Found ' . $iso_found);

		$iso_found = preg_match('/utf-8/', $xml) == 1;
		$this->assertFalse($iso_found, 'Encoding should not be utf-8 in ' . $xml);

		$xml       = qp('<?xml version="1.0" encoding="utf-8"?><test/>', null, ['encoding' => 'iso-8859-1'])->xml();
		$iso_found = preg_match('/utf-8/', $xml) == 1;
		$this->assertTrue($iso_found, 'Encoding should be utf-8 in ' . $xml);

		$iso_found = preg_match('/iso-8859-1/', $xml) == 1;
		$this->assertFalse($iso_found, 'Encoding should not be utf-8 in ' . $xml);
	}

	public function testQPAbstractFactory()
	{
		$options = ['QueryPath_class' => QueryPathExtended::class];
		$qp      = qp(null, null, $options);
		$this->assertTrue($qp instanceof QueryPathExtended, 'Is instance of extending class.');
		$this->assertTrue($qp->foonator(), 'Has special foonator() function.');
	}

	public function testQPAbstractFactoryIterating()
	{
		$xml     = '<?xml version="1.0"?><l><i/><i/><i/><i/><i/></l>';
		$options = ['QueryPath_class' => QueryPathExtended::class];
		foreach (qp($xml, 'i', $options) as $item) {
			$this->assertTrue($item instanceof QueryPathExtended, 'Is instance of extending class.');
		}
	}

	public function testFailedCall()
	{
		$this->expectException(Exception::class);

		// This should hit __call() and then fail.
		qp()->fooMethod();
	}

	public function testFailedObjectConstruction()
	{
		$this->expectException(Exception::class);

		qp(new stdClass());
	}

	public function testFailedHTTPLoad()
	{
		$this->expectException(ParseException::class);

		try {
			qp('http://localhost:8877/no_such_file.xml');
		} catch (Exception $e) {
			//print $e->getMessage();
			throw $e;
		}
	}

	public function testFailedHTTPLoadWithContext()
	{
		$this->expectException(ParseException::class);

		try {
			qp('http://localhost:8877/no_such_file.xml', null, ['foo' => 'bar']);
		} catch (Exception $e) {
			//print $e->getMessage();
			throw $e;
		}
	}

	public function testFailedParseHTMLElement()
	{
		$this->requireLegacyHtmlParser();

		$this->expectException(ParseException::class);

		try {
			qp('<foo>&foonator;</foo>', null);
		} catch (Exception $e) {
			//print $e->getMessage();
			throw $e;
		}
	}

	public function testFailedParseXMLElement()
	{
		$this->expectException(ParseException::class);

		try {
			qp('<?xml version="1.0"?><foo><bar>foonator;</foo>', null);
		} catch (Exception $e) {
			//print $e->getMessage();
			throw $e;
		}
	}

	public function testFailedParseReportsWarning()
	{
		$this->expectException(ParseException::class);
		$this->expectExceptionMessage('DOMDocument::loadXML()');
		$this->expectExceptionCode(E_WARNING);

		qp('<?xml version="1.0"?><foo><bar>foonator;</foo>', null);
	}

	public function testIgnoreParserWarnings()
	{
		$qp = @qp('<html><body><b><i>BAD!</b></i></body>', null, ['ignore_parser_warnings' => true]);
		$this->assertTrue(strpos($qp->html(), '<i>BAD!</i>') !== false);

		Options::merge(['ignore_parser_warnings' => true]);
		$qp = @qp('<html><body><b><i>BAD!</b></i></body>');
		$this->assertTrue(strpos($qp->html(), '<i>BAD!</i>') !== false);

		$qp = @qp('<html><body><blarg>BAD!</blarg></body>');
		$this->assertTrue(strpos($qp->html(), '<blarg>BAD!</blarg>') !== false, $qp->html());
		Options::set([]); // Reset to empty options.
	}

	public function testFailedParseNonMarkup()
	{
		$this->expectException(ParseException::class);

		try {
			qp('<23dfadf', null);
		} catch (Exception $e) {
			//print $e->getMessage();
			throw $e;
		}
	}

	public function testFailedParseEntity()
	{
		$this->expectException(ParseException::class);

		try {
			qp('<?xml version="1.0"?><foo>&foonator;</foo>', null);
		} catch (Exception $e) {
			//print $e->getMessage();
			throw $e;
		}
	}

	public function testReplaceEntitiesOption()
	{
		$path = '<?xml version="1.0"?><root/>';
		$xml  = qp($path, null, ['replace_entities' => true])->xml('<foo>&</foo>')->xml();
		$this->assertTrue(strpos($xml, '<foo>&amp;</foo>') !== false);

		$xml = qp($path, null, ['replace_entities' => true])->html('<foo>&</foo>')->xml();
		$this->assertTrue(strpos($xml, '<foo>&amp;</foo>') !== false);

		$xml = qp($path, null, ['replace_entities' => true])->xhtml('<foo>&</foo>')->xml();
		$this->assertTrue(strpos($xml, '<foo>&amp;</foo>') !== false);

		Options::set(['replace_entities' => true]);
		$this->assertTrue(strpos($xml, '<foo>&amp;</foo>') !== false);
		Options::set([]);
	}

	/**
	 * @group basic
	 */
	public function testFind()
	{
		$file = DATA_FILE;
		$qp   = qp($file)->find('#head');
		$this->assertEquals(1, count($qp->get()));
		$this->assertEquals($qp->get(0)->tagName, 'head');

		$this->assertEquals('inner', qp($file)->find('.innerClass')->tag());

		$string = '<?xml version="1.0"?><root><a/>Test</root>';
		$qp     = qp($string)->find('root');
		$this->assertEquals(1, count($qp->get()), 'Check tag.');
		$this->assertEquals($qp->get(0)->tagName, 'root');

		$string = '<?xml version="1.0"?><root class="findme">Test</root>';
		$qp     = qp($string)->find('.findme');
		$this->assertEquals(1, count($qp->get()), 'Check class.');
		$this->assertEquals($qp->get(0)->tagName, 'root');
	}

	protected const HAS_XML = '<?xml version="1.0"?><root id="root"><ul id="a"><li id="a1"/><li id="a2"/></ul>'
		. '<ul id="b"><li id="b1"/><li id="b2"/><li id="b3"/></ul>'
		. '<ol id="c"><x id="x"/><li id="k"><span id="s"/></li></ol><p id="p"/><q id="q"/></root>';

	/**
	 * @dataProvider hasSelectorProvider
	 */
	public function testFindHas(string $selector, array $expected)
	{
		$this->assertSame($expected, $this->ids(qp(self::HAS_XML)->find($selector)), $selector);
	}

	public function hasSelectorProvider(): array
	{
		return [
			['ul:has(li)', ['a', 'b']],
			['root:has(ul)', ['root']],
			['ul:has(span)', []],
			['ol:has(span)', ['c']],
			['ol:has(x, span)', ['c']],
			['*:has(#k)', ['root', 'c']],
			['ul:has(li:nth-child(3))', ['b']],
			['ul:has(li:first-child)', ['a', 'b']],
			['ul:has(li:eq(1))', ['a', 'b']],
			['ul:has(li:eq(2))', ['b']],
			['ul:has(> li)', ['a', 'b']],
			['ol:has(> span)', []],
			['ol:has(> li > span)', ['c']],
			['x:has(+ li)', ['x']],
			['ul:has(+ ol)', ['b']],
			['ul:has(+ p)', []],
			['ul:has(~ p)', ['a', 'b']],
			['ul:has(~ #q)', ['a', 'b']],
			['ul:has(~ #s)', []],
			['ul:has(~ ol > li > span)', ['a', 'b']],
			['ul:has(+ ul ~ q)', ['a']],
			['ul:not(:has(li))', []],
			['ul:not(:has(span))', ['a', 'b']],
			['*:not(:has(*))', ['a1', 'a2', 'b1', 'b2', 'b3', 'x', 's', 'p', 'q']],
		];
	}

	public function testFindHasHtml5()
	{
		$html = '<!DOCTYPE html><html><body><ul id="a"><li>1</li><li>2</li></ul>'
			. '<ul id="b"><li>1</li><li>2</li><li>3</li></ul><ol id="c"></ol></body></html>';

		$this->assertSame(['body'], $this->ids(html5qp($html)->find('body:has(ul)')));
		$this->assertSame(['a', 'b'], $this->ids(html5qp($html)->find('ul:has(> li)')));
		$this->assertSame(['b'], $this->ids(html5qp($html)->find('ul:has(li:nth-child(3))')));
		$this->assertSame(['b'], $this->ids(html5qp($html)->find('ul:has(+ ol)')));
	}

	public function testFilterHas()
	{
		$this->assertSame(['a', 'b'], $this->ids(qp(self::HAS_XML, 'ul')->filter(':has(li)')));
		$this->assertSame(['b'], $this->ids(qp(self::HAS_XML, 'ul')->filter('ul:has(li:nth-child(3))')));
		$this->assertSame(['a'], $this->ids(qp(self::HAS_XML, 'ul')->filter(':has(+ ul)')));
	}

	public function testFindHasAgreesWithRemove()
	{
		$selectors = [
			'ul:has(li)',
			'root:has(ul)',
			'ul:has(> li)',
			'ul:has(li:nth-child(3))',
			'ul:has(li:first-child)',
			'ul:has(li:eq(1))',
			'ul:has(li:eq(2))',
			'x:has(+ li)',
			'ul:has(~ p)',
		];

		foreach ($selectors as $selector) {
			$this->assertSame(
				$this->ids(qp(self::HAS_XML)->remove($selector)),
				$this->ids(qp(self::HAS_XML)->find($selector)),
				$selector
			);
		}
	}

	public function testFindNotIsUnaffectedByHas()
	{
		$this->assertSame(['a1', 'a2', 'b1', 'b2', 'b3'], $this->ids(qp(self::HAS_XML)->find('li:not(#k)')));
		$this->assertSame(['k'], $this->ids(qp(self::HAS_XML)->find('li:not(:empty)')));
		$this->assertSame(['a', 'b'], $this->ids(qp(self::HAS_XML)->find('#root > *:not(ol, p, q)')));
	}

	protected function ids(DOMQuery $qp): array
	{
		$ids = [];
		foreach ($qp->get() as $node) {
			$ids[] = $node->getAttribute('id') ?: $node->tagName;
		}

		return $ids;
	}

	public function testFindInPlace()
	{
		$file = DATA_FILE;
		$qp   = qp($file)->find('#head');
		$this->assertEquals(1, count($qp->get()));
		$this->assertEquals($qp->get(0)->tagName, 'head');

		$this->assertEquals('inner', qp($file)->find('.innerClass')->tag());

		$string = '<?xml version="1.0"?><root><a/>Test</root>';
		$qp     = qp($string)->find('root');
		$this->assertEquals(1, count($qp->get()), 'Check tag.');
		$this->assertEquals($qp->get(0)->tagName, 'root');

		$string = '<?xml version="1.0"?><root class="findme">Test</root>';
		$qp     = qp($string)->find('.findme');
		$this->assertEquals(1, count($qp->get()), 'Check class.');
		$this->assertEquals($qp->get(0)->tagName, 'root');
	}

	/**
	 * @group basic
	 */
	public function testTop()
	{
		$file = DATA_FILE;
		$qp   = qp($file)->find('li');
		$this->assertGreaterThan(2, $qp->count());
		$this->assertEquals(1, $qp->top()->count());

		// Added for QP 2.0
		$xml = '<?xml version="1.0"?><root><u><l/><l/><l/></u><u/></root>';
		$qp  = qp($xml, 'l');
		$this->assertEquals(3, $qp->count());
		$this->assertEquals(2, $qp->top('u')->count());
	}

	/**
	 * @group basic
	 */
	public function testAttr()
	{
		$file = DATA_FILE;

		$qp = qp($file)->find('#head');
		$this->assertEquals(1, $qp->count());
		$this->assertEquals($qp->get(0)->getAttribute('id'), $qp->attr('id'));

		$qp->attr('foo', 'bar');
		$this->assertEquals('bar', $qp->attr('foo'));

		$qp->attr(['foo2' => 'bar', 'foo3' => 'baz']);
		$this->assertEquals('baz', $qp->attr('foo3'));

		// Check magic nodeType attribute:
		$this->assertEquals(XML_ELEMENT_NODE, qp($file)->find('#head')->attr('nodeType'));

		// Since QP 2.1
		$xml   = '<?xml version="1.0"?><root><one a1="1" a2="2" a3="3"/></root>';
		$qp    = qp($xml, 'one');
		$attrs = $qp->attr();
		$this->assertEquals(3, count($attrs), 'Three attributes');
		$this->assertEquals('1', $attrs['a1'], 'Attribute a1 has value 1.');
	}

	/**
	 * @group basic
	 */
	public function testHasAttr()
	{
		$xml = '<?xml version="1.0"?><root><div foo="bar"/></root>';

		$this->assertFalse(qp($xml, 'root')->hasAttr('foo'));
		$this->assertTrue(qp($xml, 'div')->hasAttr('foo'));

		$xml = '<?xml version="1.0"?><root><div foo="bar"/><div foo="baz"></div></root>';
		$this->assertTrue(qp($xml, 'div')->hasAttr('foo'));

		$xml = '<?xml version="1.0"?><root><div bar="bar"/><div foo="baz"></div></root>';
		$this->assertFalse(qp($xml, 'div')->hasAttr('foo'));

		$xml = '<?xml version="1.0"?><root><div bar="bar"/><div bAZ="baz"></div></root>';
		$this->assertFalse(qp($xml, 'div')->hasAttr('foo'));
	}

	public function testVal()
	{
		$qp = qp('<?xml version="1.0"?><foo><bar value="test"/></foo>', 'bar');
		$this->assertEquals('test', $qp->val());

		$qp = qp('<?xml version="1.0"?><foo><bar/></foo>', 'bar')->val('test');
		$this->assertEquals('test', $qp->attr('value'));
	}

	public function testCss()
	{
		$file = DATA_FILE;
		$this->assertEquals('foo: bar;', qp($file, 'unary')->css('foo', 'bar')->attr('style'));
		$this->assertEquals('foo: bar;', qp($file, 'unary')->css('foo', 'bar')->css());
		$this->assertEquals('foo: bar;', qp($file, 'unary')->css(['foo' => 'bar'])->css());

		// Issue #28: Setting styles in sequence should not result in the second
		// style overwriting the first style:
		$qp = qp($file, 'unary')->css('color', 'blue')->css('background-color', 'white');

		$expects = 'color: blue;background-color: white;';
		$actual  = $qp->css();
		$this->assertEquals(bin2hex($expects), bin2hex($actual), 'Two css calls should result in two attrs.');

		// Make sure array merges work.
		$qp = qp($file, 'unary')->css('a', 'a')->css(['b' => 'b', 'c' => 'c']);
		$this->assertEquals('a: a;b: b;c: c;', $qp->css());

		// Make sure that second assignment overrides first assignment.
		$qp = qp($file, 'unary')->css('a', 'a')->css(['b' => 'b', 'a' => 'c']);
		$this->assertEquals('a: c;b: b;', $qp->css());
	}

	public function testCssMergesIntoEachElementsOwnStyle()
	{
		$html = '<div><p style="color: red"></p><p style="font-size: 2px; margin: 5px"></p><p></p></div>';

		$qp = html5qp($html, 'p')->css('margin', '0');
		$this->assertSame('color: red;margin: 0;', $qp->get(0)->getAttribute('style'));
		$this->assertSame('font-size: 2px;margin: 0;', $qp->get(1)->getAttribute('style'));
		$this->assertSame('margin: 0;', $qp->get(2)->getAttribute('style'));

		$qp = html5qp($html, 'p')->css(['margin' => '0', 'color' => 'blue']);
		$this->assertSame('color: blue;margin: 0;', $qp->get(0)->getAttribute('style'));
		$this->assertSame('font-size: 2px;margin: 0;color: blue;', $qp->get(1)->getAttribute('style'));
		$this->assertSame('margin: 0;color: blue;', $qp->get(2)->getAttribute('style'));

		// The getter still returns the first element's style, unparsed.
		$this->assertSame('color: red', html5qp($html, 'p')->css());
	}

	public function testRemoveAttr()
	{
		$file = DATA_FILE;

		$qp = qp($file, 'inner')->removeAttr('class');
		$this->assertEquals(2, $qp->count());
		$this->assertFalse($qp->get(0)->hasAttribute('class'));
	}

	/**
	 * Match sets from contents() that mix an element with non-element nodes.
	 *
	 * @return array
	 *   The XML, and whether the element is the first node of the set.
	 */
	public function nonElementMatchSetProvider(): array
	{
		$element = '<a class="c" x="1" style="color: blue;"/>';
		$others  = [
			'text'                   => 'text',
			'comment'                => '<!--comment-->',
			'CDATA'                  => '<![CDATA[cdata]]>',
			'processing instruction' => '<?pi data?>',
		];

		$sets = [];
		foreach ($others as $kind => $node) {
			$sets[$kind . ' first'] = ['<?xml version="1.0"?><root>' . $node . $element . '</root>', false];
		}
		$sets['non-elements after an element'] = [
			'<?xml version="1.0"?><root>' . $element . implode('', $others) . '</root>',
			true,
		];

		return $sets;
	}

	/**
	 * The contents() of the provider's root, and the <a> element among them.
	 *
	 * @return array
	 */
	private function contentsWithElement($xml): array
	{
		$qp = qp($xml, 'root')->contents();

		return [$qp, $qp->top('a')->get(0)];
	}

	/**
	 * @dataProvider nonElementMatchSetProvider
	 */
	public function testAttrWithNonElementNodes($xml, $elementFirst)
	{
		[$qp, $a] = $this->contentsWithElement($xml);

		$this->assertSame($elementFirst ? '1' : null, $qp->attr('x'));
		$this->assertSame($elementFirst ? ['class' => 'c', 'x' => '1', 'style' => 'color: blue;'] : null, $qp->attr());
		$this->assertSame($qp->get(0)->nodeType, $qp->attr('nodeType'));

		$this->assertSame($qp, $qp->attr('y', '2'));
		$this->assertSame('2', $a->getAttribute('y'));

		$this->assertSame($qp, $qp->attr(['z' => '3']));
		$this->assertSame('3', $a->getAttribute('z'));
	}

	/**
	 * @dataProvider nonElementMatchSetProvider
	 */
	public function testCssWithNonElementNodes($xml, $elementFirst)
	{
		[$qp, $a] = $this->contentsWithElement($xml);

		$this->assertSame($qp, $qp->css('margin', '0'));
		$this->assertSame('color: blue;margin: 0;', $a->getAttribute('style'));
		$this->assertSame($elementFirst ? 'color: blue;margin: 0;' : null, $qp->css());
	}

	/**
	 * @dataProvider nonElementMatchSetProvider
	 */
	public function testClassMethodsWithNonElementNodes($xml)
	{
		[$qp, $a] = $this->contentsWithElement($xml);

		$this->assertTrue($qp->hasClass('c'));
		$this->assertFalse($qp->hasClass('d'));

		$this->assertSame($qp, $qp->addClass('d'));
		$this->assertSame('c d', $a->getAttribute('class'));

		$this->assertSame($qp, $qp->removeClass('c'));
		$this->assertSame('d', $a->getAttribute('class'));

		$this->assertSame($qp, $qp->removeClass());
		$this->assertFalse($a->hasAttribute('class'));
	}

	/**
	 * @dataProvider nonElementMatchSetProvider
	 */
	public function testHasAttrAndRemoveAttrWithNonElementNodes($xml)
	{
		[$qp, $a] = $this->contentsWithElement($xml);

		$this->assertTrue($qp->hasAttr('x'));
		$this->assertFalse($qp->hasAttr('y'));

		$this->assertSame($qp, $qp->removeAttr('x'));
		$this->assertFalse($a->hasAttribute('x'));
		$this->assertFalse($qp->hasAttr('x'));
	}

	/**
	 * @dataProvider nonElementMatchSetProvider
	 */
	public function testFirstAndLastWithNonElementNodes($xml)
	{
		[$qp, $a] = $this->contentsWithElement($xml);

		$this->assertSame([$a], $qp->first()->get());
		$this->assertSame([$a], $qp->last()->get());
	}

	public function testEq()
	{
		$file = DATA_FILE;
		$qp   = qp($file)->find('li')->eq(0);
		$this->assertEquals(1, $qp->count());
		$this->assertEquals($qp->attr('id'), 'one');
		$this->assertEquals(1, qp($file, 'inner')->eq(0)->count());
		$this->assertEquals(1, qp($file, 'li')->eq(0)->count());
		$this->assertEquals("Hello", qp($file, 'li')->eq(0)->text());
		$this->assertEquals("Last", qp($file, 'li')->eq(3)->text());
	}

	public function testIs()
	{
		$file = DATA_FILE;
		$this->assertTrue(qp($file)->find('#one')->is('#one'));
		$this->assertTrue(qp($file)->find('li')->is('#one'));

		$qp  = qp($file)->find('#one');
		$ele = $qp->get(0);
		$this->assertTrue($qp->top('#one')->is($ele));

		$qp   = qp($file)->find('#one');
		$ele  = $qp->get(0);
		$ele2 = $qp->top('#two')->get(0);

		$list = new SplDoublyLinkedList();
		$list->push($ele);
		$list->push($ele2);
		$this->assertEquals(2, count($list));
		//$this->assertEquals(2, )
		$this->assertTrue($qp->top('#one,#two')->is($list));
	}

	public function testIndex()
	{
		$xml = '<?xml version="1.0"?><foo><bar id="one"/><baz id="two"/></foo>';
		$qp  = qp($xml, 'bar');
		$e1  = $qp->get(0);
		$this->assertEquals(0, $qp->find('bar')->index($e1));
		$this->assertFalse($qp->top()->find('#two')->index($e1));
	}

	public function testFilter()
	{
		$file = DATA_FILE;

		// filter() narrows the current match set to the members that match the selector.
		// It does not search their descendants: <root> and <inner> are not <li> elements,
		// so an 'li' filter removes them both.
		$this->assertEquals(0, qp($file)->filter('li')->count());
		$this->assertEquals(0, qp($file, 'inner')->filter('li')->count());

		$this->assertEquals(2, qp($file, 'inner')->filter('inner')->count());
		$this->assertEquals(5, qp($file, 'li')->filter('li')->count());

		$this->assertEquals(1, qp($file, 'inner')->filter('#inner-two')->count());
		$this->assertEquals('inner-two', qp($file, 'inner')->filter('#inner-two')->attr('id'));

		// The original set's ordering is preserved.
		$this->assertEquals('inner-one', qp($file, 'inner')->filter('inner')->eq(0)->attr('id'));
		$this->assertEquals('inner-two', qp($file, 'inner')->filter('inner')->eq(1)->attr('id'));
	}

	/**
	 * filter() used to keep any element that *contained* a match, which is what has()
	 * does. This pins the difference, and documents the migration path for anyone who
	 * was relying on the old behaviour.
	 */
	public function testFilterMatchesTheSetRatherThanItsDescendants()
	{
		$file = DATA_FILE;

		$this->assertEquals(2, qp($file, 'inner')->has('li')->count());
		$this->assertEquals(1, qp($file)->has('li')->count());
	}

	/**
	 * A selector that describes a position within the match set has to be evaluated
	 * against the whole set, not against each member in turn.
	 */
	public function testFilterEvaluatesTheSelectorAgainstTheWholeSet()
	{
		$file = DATA_FILE;

		$this->assertEquals('one', qp($file, 'li')->filter(':first')->attr('id'));
		$this->assertEquals('two', qp($file, 'li')->filter(':eq(1)')->attr('id'));
		$this->assertCount(2, qp($file, 'li')->filter(':odd'));

		// :scope refers to the document element, exactly as it does in find().
		$this->assertEquals(0, qp($file, 'inner')->filter(':scope')->count());
		$this->assertEquals(1, qp($file, 'root')->filter(':scope')->count());
	}

	public function selectorMethodProvider(): array
	{
		$methods = [
			'is', 'filter', 'not', 'children', 'siblings', 'parent', 'parents', 'parentsUntil',
			'closest', 'next', 'nextAll', 'nextUntil', 'prev', 'prevAll', 'prevUntil',
		];

		return array_combine($methods, array_map(function ($method) {
			return [$method];
		}, $methods));
	}

	/**
	 * Every method that tests nodes against a selector reports a malformed one. <d> has a
	 * parent, ancestors, siblings on both sides and a child, so each method has a candidate
	 * to test it against.
	 *
	 * @dataProvider selectorMethodProvider
	 */
	public function testSelectorMethodsRejectAnInvalidSelector($method)
	{
		$qp = qp('<?xml version="1.0"?><root><b><c/><d><g/></d><e/></b></root>', 'd');

		$this->expectException(\QueryPath\CSS\ParseException::class);
		$qp->$method('[foo');
	}

	/**
	 * filter(), is() and not() have no "no selector" form, so an empty selector is malformed.
	 *
	 * @testWith ["filter"]
	 *           ["is"]
	 *           ["not"]
	 */
	public function testFilterIsAndNotRejectAnEmptySelector($method)
	{
		$this->expectException(\QueryPath\CSS\ParseException::class);
		qp(DATA_FILE, 'li')->$method('');
	}

	public function testFilterPreg()
	{
		$xml = '<?xml version="1.0"?><root><div id="one">Foo</div><div>Moo</div></root>';
		$qp  = qp($xml, 'div')->filterPreg('/Foo/');

		$this->assertEquals(1, $qp->count());

		// Check to make sure textContent is collected correctly.
		$xml = '<?xml version="1.0"?><root><div>Hello <i>World</i></div></root>';
		$qp  = qp($xml, 'div')->filterPreg('/Hello\sWorld/');

		$this->assertEquals(1, $qp->count());
	}

	public function testFilterLambda()
	{
		if (!function_exists('create_function')) {
			$this->expectException(Exception::class);
			$this->expectExceptionMessage('Use filterCallback() with a closure instead.');
		}

		$file = DATA_FILE;
		// Get all evens:
		$l = 'return (($index + 1) % 2 == 0);';
		$this->assertEquals(2, qp($file, 'li')->filterLambda($l)->count());
	}

	public function filterCallbackFunction($index, $item)
	{
		return (($index + 1) % 2 === 0);
	}


	public function testFilterCallback()
	{
		$file = DATA_FILE;
		$cb   = [$this, 'filterCallbackFunction'];
		$this->assertEquals(2, qp($file, 'li')->filterCallback($cb)->count());
	}

	public function testFailedFilterCallback()
	{
		$this->expectException(Exception::class);

		$file = DATA_FILE;
		$cb   = [$this, 'noSuchFunction'];
		qp($file, 'li')->filterCallback($cb)->count();
	}

	public function testFailedMapCallback()
	{
		$this->expectException(Exception::class);

		$file = DATA_FILE;
		$cb   = [$this, 'noSuchFunction'];
		qp($file, 'li')->map($cb)->count();
	}


	public function testNot()
	{
		$file = DATA_FILE;

		// Test with selector
		$qp = qp($file, 'li:odd')->not('#one');
		$this->assertEquals(2, $qp->count());

		// Test with DOM Element
		$qp = qp($file, 'li');
		$el = $qp->branch()->filter('#one')->get(0);
		$this->assertTrue($el instanceof DOMElement, "Is DOM element.");
		$this->assertEquals(4, $qp->not($el)->count());

		// Test with array of DOM Elements
		$qp  = qp($file, 'li');
		$arr = $qp->get();
		$this->assertEquals(count($arr), $qp->count());
		array_shift($arr);
		$this->assertEquals(1, $qp->not($arr)->count());
	}

	public function testNotRemovesTheSameNodesForEveryArgumentType()
	{
		$qp      = qp(DATA_FILE, 'li');
		$exclude = $qp->branch()->filter('#one, #three');
		$ids     = function ($q) {
			return array_map(function ($n) {
				return $n->getAttribute('id');
			}, $q->get());
		};

		$expected = ['two', 'four', 'five'];
		$this->assertSame($expected, $ids($qp->not('#one, #three')), 'Selector');
		$this->assertSame($expected, $ids($qp->not($exclude->get())), 'Array');
		$this->assertSame($expected, $ids($qp->not($exclude->get(null, true))), 'SplObjectStorage');
		$this->assertSame(['two', 'three', 'four', 'five'], $ids($qp->not($exclude->get(0))), 'DOMElement');
	}

	public function testSlice()
	{
		$file = DATA_FILE;
		// There are five <li> elements
		$qp = qp($file, 'li')->slice(1);
		$this->assertEquals(4, $qp->count());

		// The first item in the matches should be #two.
		$this->assertEquals('two', $qp->attr('id'));

		// THe last item should be #five
		$this->assertEquals('five', $qp->eq(3)->attr('id'));

		// This should not throw an error.
		$this->assertEquals(4, qp($file, 'li')->slice(1, 9)->count());

		$this->assertEquals(0, qp($file, 'li')->slice(9)->count());

		// The first item should be #two, the last #three
		$qp = qp($file, 'li')->slice(1, 2);
		$this->assertEquals(2, $qp->count());
		$this->assertEquals('two', $qp->attr('id'));
		$this->assertEquals('three', $qp->eq(1)->attr('id'));
	}

	public function mapCallbackFunction($index, $item)
	{
		if ($index == 1) {
			return false;
		}
		if ($index == 2) {
			return [1, 2, 3];
		}

		return $index;
	}

	public function testMap()
	{
		$file = DATA_FILE;
		$fn   = 'mapCallbackFunction';
		$this->assertEquals(7, qp($file, 'li')->map([$this, $fn])->count());
	}

	public function eachCallbackFunction($index, $item)
	{
		if ($index < 2) {
			qp($item)->attr('class', 'test');
		} else {
			return false;
		}
	}

	public function testEach()
	{
		$file = DATA_FILE;
		$fn   = 'eachCallbackFunction';
		$res  = qp($file, 'li')->each([$this, $fn]);
		$this->assertEquals(5, $res->count());
		$this->assertFalse($res->get(4)->getAttribute('class') === null);
		$this->assertEquals('test', $res->eq(1)->attr('class'));

		// Test when each runs out of things to test before returning.
		$res = qp($file, '#one')->each([$this, $fn]);
		$this->assertEquals(1, $res->count());
	}

	public function testEachOnInvalidCallback()
	{
		$this->expectException(Exception::class);

		$file = DATA_FILE;
		$fn   = 'eachCallbackFunctionFake';
		$res  = qp($file, 'li')->each([$this, $fn]);
	}

	public function testEachLambda()
	{
		if (!function_exists('create_function')) {
			$this->expectException(Exception::class);
			$this->expectExceptionMessage('Use each() with a closure instead.');
		}

		$file = DATA_FILE;
		$fn   = 'qp($item)->attr("class", "foo");';
		$res  = qp($file, 'li')->eachLambda($fn);
		$this->assertEquals('foo', $res->eq(1)->attr('class'));
	}

	public function testDeepest()
	{
		$str     = '<?xml version="1.0" ?>
    <root>
      <one/>
      <one><two/></one>
      <one><two><three/></two></one>
      <one><two><three><four/></three></two></one>
      <one/>
      <one><two><three><banana/></three></two></one>
    </root>';
		$deepest = qp($str)->deepest();
		$this->assertEquals(2, $deepest->count());
		$this->assertEquals('four', $deepest->get(0)->tagName);
		$this->assertEquals('banana', $deepest->get(1)->tagName);

		$deepest = qp($str, 'one')->deepest();
		$this->assertEquals(2, $deepest->count());
		$this->assertEquals('four', $deepest->get(0)->tagName);
		$this->assertEquals('banana', $deepest->get(1)->tagName);

		$str = '<?xml version="1.0" ?>
    <root>
      CDATA
    </root>';
		$this->assertEquals(1, qp($str)->deepest()->count());
	}

	public function testTag()
	{
		$file = DATA_FILE;
		$this->assertEquals('li', qp($file, 'li')->tag());
		$this->assertSame('', qp($file, 'nonexistent')->tag());
	}

	/**
	 * Issue #93
	 *
	 * @dataProvider nonElementMatchSetProvider
	 */
	public function testTagFirstMatchOfContents($xml, $elementFirst)
	{
		$this->assertSame($elementFirst ? 'a' : '', qp($xml, 'root')->contents()->tag());
	}

	public function testAppend()
	{
		$file = DATA_FILE;
		$this->assertEquals(1, qp($file, 'unary')->append('<test/>')->find(':root > unary > test')->count());
		$qp = qp($file, '#inner-one')->append('<li id="appended"/>');

		$appended = $qp->find('#appended');
		$this->assertEquals(1, $appended->count());
		$this->assertNull($appended->get(0)->nextSibling);

		$this->assertEquals(2, qp($file, 'inner')->append('<test/>')->top()->find('test')->count());
		$this->assertEquals(
			2,
			qp($file, 'inner')->append(qp('<?xml version="1.0"?><test/>'))->top()->find('test')->count()
		);
		$this->assertEquals(4, qp($file, 'inner')->append(qp(
			'<?xml version="1.0"?><root><test/><test/></root>',
			'test'
		))->top()->find('test')->count());

		// Issue #6: This seems to break on Debian Etch systems... no idea why.
		$this->assertEquals('test', qp()->append('<test/>')->top()->tag());

		// Issue #7: Failure issues warnings
		// This seems to be working as expected -- libxml emits
		// parse errors.
		//$this->assertEquals(NULL, qp()->append('<test'));

		// Test loading SimpleXML.
		$simp = simplexml_load_file($file);
		$qp   = qp('<?xml version="1.0"?><foo/>')->append($simp);
		$this->assertEquals(1, $qp->find('root')->count());

		// Test with replace entities turned on:
		$qp = qp($file, 'root', ['replace_entities' => true])->append('<p>&raquo;</p>');
		// Note that we are using a UTF-8 » character, not an ASCII 187. This seems to cause
		// problems on some Windows IDEs. So here we do it the ugly way.
		$utf8raquo = '<p>' . mb_convert_encoding(chr(187), 'utf-8', 'iso-8859-1') . '</p>';
		//$this->assertEquals('<p>»</p>', $qp->find('p')->html(), 'Entities are decoded to UTF-8 correctly.');
		$this->assertEquals($utf8raquo, $qp->find('p')->html(), 'Entities are decoded to UTF-8 correctly.');

		// Test with empty, mainly to make sure it doesn't explode.
		$this->assertTrue(qp($file)->append('') instanceof DOMQuery);
	}

	public function testAppendBadMarkup()
	{
		$this->expectException(ParseException::class);

		$file = DATA_FILE;
		try {
			qp($file, 'root')->append('<foo><bar></foo>');
		} catch (Exception $e) {
			//print $e->getMessage();
			throw $e;
		}
	}

	public function testAppendBadObject()
	{
		$this->expectException(Exception::class);

		$file = DATA_FILE;
		try {
			qp($file, 'root')->append(new stdClass);
		} catch (Exception $e) {
			//print $e->getMessage();
			throw $e;
		}
	}

	public function testAppendTo()
	{
		$file = DATA_FILE;
		$dest = qp('<?xml version="1.0"?><root><dest/></root>', 'dest');
		$qp   = qp($file, 'li')->appendTo($dest);
		$this->assertEquals(5, $dest->find(':root li')->count());
	}

	public function testPrepend()
	{
		$file = DATA_FILE;
		$this->assertEquals(1, qp($file, 'unary')->prepend('<test/>')->find(':root > unary > test')->count());
		$qp = qp($file, '#inner-one')->prepend('<li id="appended"/>')->find('#appended');
		$this->assertEquals(1, $qp->count());
		$this->assertNull($qp->get(0)->previousSibling);

		// Test repeated insert
		$this->assertEquals(2, qp($file, 'inner')->prepend('<test/>')->top()->find('test')->count());
		$this->assertEquals(4, qp($file, 'inner')->prepend(qp(
			'<?xml version="1.0"?><root><test/><test/></root>',
			'test'
		))->top()->find('test')->count());
	}

	public function testPrependTo()
	{
		$file = DATA_FILE;
		$dest = qp('<?xml version="1.0"?><root><dest/></root>', 'dest');
		$qp   = qp($file, 'li')->prependTo($dest);
		$this->assertEquals(5, $dest->find(':root li')->count());
	}

	public function testBefore()
	{
		$file = DATA_FILE;
		$this->assertEquals(1, qp($file, 'unary')->before('<test/>')->top(':root > test ~ unary')->count());
		$this->assertEquals(1, qp($file, 'unary')->before('<test/>')->top('head ~ test')->count());
		$this->assertEquals(
			'unary',
			qp($file, 'unary')->before('<test/>')->top(':root > test')->get(0)->nextSibling->tagName
		);

		// Test repeated insert
		$this->assertEquals(2, qp($file, 'inner')->before('<test/>')->top()->find('test')->count());
		$this->assertEquals(4, qp($file, 'inner')->before(qp(
			'<?xml version="1.0"?><root><test/><test/></root>',
			'test'
		))->top()->find('test')->count());
	}

	public function testAfter()
	{
		$file = DATA_FILE;
		$this->assertEquals(1, qp($file, 'unary')->after('<test/>')->top(':root > unary ~ test')->count());
		$this->assertEquals(
			'unary',
			qp($file, 'unary')->after('<test/>')->top(':root > test')->get(0)->previousSibling->tagName
		);

		$this->assertEquals(2, qp($file, 'inner')->after('<test/>')->top()->find('test')->count());
		$this->assertEquals(4, qp($file, 'inner')->after(qp(
			'<?xml version="1.0"?><root><test/><test/></root>',
			'test'
		))->top()->find('test')->count());
	}

	public function testInsertBefore()
	{
		$file = DATA_FILE;
		$dest = qp('<?xml version="1.0"?><root><dest/></root>', 'dest');
		$qp   = qp($file, 'li')->insertBefore($dest);
		$this->assertEquals(5, $dest->top(':root > li')->count());
		$this->assertEquals('li', $dest->end()->find('dest')->get(0)->previousSibling->tagName);
	}

	public function testInsertAfter()
	{
		$file = DATA_FILE;
		$dest = qp('<?xml version="1.0"?><root><dest/></root>', 'dest');
		$qp   = qp($file, 'li')->insertAfter($dest);
		//print $dest->get(0)->ownerDocument->saveXML();
		$this->assertEquals(5, $dest->top(':root > li')->count());
	}

	public function testReplaceWith()
	{
		$file = DATA_FILE;
		$qp   = qp($file, 'unary')->replaceWith('<test><foo/></test>')->top('test');
		//print $qp->get(0)->ownerDocument->saveXML();
		$this->assertEquals(1, $qp->count());

		$qp = qp($file, 'unary')->replaceWith(qp('<?xml version="1.0"?><root><test/><test/></root>', 'test'));
		//print $qp->get(0)->ownerDocument->saveXML();
		$this->assertEquals(2, $qp->top()->find('test')->count());
	}

	public function testReplaceAll()
	{
		$qp1 = qp('<?xml version="1.0"?><root><l/><l/></root>');
		$doc = qp('<?xml version="1.0"?><bob><m/><m/></bob>')->get(0)->ownerDocument;

		$qp2 = $qp1->find('l')->replaceAll('m', $doc);

		$this->assertEquals(2, $qp2->top()->find('l')->count());
	}

	public function testUnwrap()
	{

		// Unwrap center, and make sure junk goes away.
		$xml = '<?xml version="1.0"?><root><wrapper><center/><junk/></wrapper></root>';
		$qp  = qp($xml, 'center')->unwrap();
		$this->assertEquals('root', $qp->top('center')->parent()->tag());
		$this->assertEquals(0, $qp->top('junk')->count());

		// Make sure it works on two nodes in the same parent.
		$xml = '<?xml version="1.0"?><root><wrapper><center id="1"/><center id="2"/></wrapper></root>';
		$qp  = qp($xml, 'center')->unwrap();

		// Make sure they were unwrapped
		$this->assertEquals('root', $qp->top('center')->parent()->tag());

		// Make sure both get copied.
		$this->assertEquals(2, $qp->top('center')->count());

		// Make sure they are in order.
		$this->assertEquals('2', $qp->top('center:last')->attr('id'));

		// Test on root element.
		$xml = '<?xml version="1.0"?><root><center/></root>';
		$qp  = qp($xml, 'center')->unwrap();
		$this->assertEquals('center', $qp->top()->tag());
	}

	public function testFailedUnwrap()
	{
		$this->expectException(Exception::class);

		// Cannot unwrap the root element.
		$xml = '<?xml version="1.0"?><root></root>';
		$qp  = qp($xml, 'root')->unwrap();
		$this->assertEquals('center', $qp->top()->tag());
	}

	public function testWrap()
	{
		$file = DATA_FILE;
		$xml  = qp($file, 'unary')->wrap('');
		$this->assertTrue($xml instanceof DOMQuery);

		$xml = qp($file, 'unary')->wrap('<test id="testWrap"></test>')->get(0)->ownerDocument->saveXML();
		$this->assertEquals(1, qp($xml, '#testWrap')->get(0)->childNodes->length);

		$xml = qp(
			$file,
			'unary'
		)->wrap(qp(
			'<?xml version="1.0"?><root><test id="testWrap"></test><test id="ignored"></test></root>',
			'test'
		))->get(0)->ownerDocument->saveXML();
		$this->assertEquals(1, qp($xml, '#testWrap')->get(0)->childNodes->length);

		$xml = qp($file, 'li')->wrap('<test class="testWrap"></test>')->get(0)->ownerDocument->saveXML();
		$this->assertEquals(5, qp($xml, '.testWrap')->count());

		$xml = qp(
			$file,
			'li'
		)->wrap('<test class="testWrap"><inside><center/></inside></test>')->get(0)->ownerDocument->saveXML();
		$this->assertEquals(5, qp($xml, '.testWrap > inside > center > li')->count());
	}

	public function testWrapAll()
	{
		$file = DATA_FILE;

		$xml = qp($file, 'unary')->wrapAll('');
		$this->assertTrue($xml instanceof DOMQuery);

		$xml = qp($file, 'unary')->wrapAll('<test id="testWrap"></test>')->get(0)->ownerDocument->saveXML();
		$this->assertEquals(1, qp($xml, '#testWrap')->get(0)->childNodes->length);

		$xml = qp(
			$file,
			'unary'
		)->wrapAll(qp(
			'<?xml version="1.0"?><root><test id="testWrap"></test><test id="ignored"></test></root>',
			'test'
		))->get(0)->ownerDocument->saveXML();
		$this->assertEquals(1, qp($xml, '#testWrap')->get(0)->childNodes->length);

		$xml = qp(
			$file,
			'li'
		)->wrapAll('<test class="testWrap"><inside><center/></inside></test>')->get(0)->ownerDocument->saveXML();
		$this->assertEquals(5, qp($xml, '.testWrap > inside > center > li')->count());

		// verify wrapAll() returns DomQuery object is no matches
		$this->assertInstanceOf(DOMQuery::class, qp($file, '#non-existing-selector')->wrapAll(''));
	}

	public function testWrapInner()
	{
		$file = DATA_FILE;

		$this->assertTrue(qp($file, '#inner-one')->wrapInner('') instanceof DOMQuery);

		$xml = qp($file, '#inner-one')->wrapInner('<test class="testWrap"></test>')->get(0)->ownerDocument->saveXML();
		// FIXME: 9 includes text nodes. Should fix this.
		$this->assertEquals(9, qp($xml, '.testWrap')->get(0)->childNodes->length);

		$xml = qp($file, 'inner')->wrapInner('<test class="testWrap"></test>')->get(0)->ownerDocument->saveXML();
		$this->assertEquals(9, qp($xml, '.testWrap')->get(0)->childNodes->length);
		$this->assertEquals(3, qp($xml, '.testWrap')->get(1)->childNodes->length);

		$qp = qp(
			$file,
			'inner'
		)->wrapInner(qp(
			'<?xml version="1.0"?><root><test class="testWrap"/><test class="ignored"/></root>',
			'test'
		));
		$this->assertEquals(2, $qp->find('inner > .testWrap')->count());
		$this->assertEquals(0, $qp->find('.ignore')->count());
	}

	public function testRemove()
	{
		$file   = DATA_FILE;
		$qp     = qp($file, 'li');
		$start  = $qp->count();
		$finish = $qp->remove()->count();
		$this->assertEquals($start, $finish);
		$this->assertEquals(0, $qp->find(':root li')->count());

		// Test for Issue #55
		$data = '<?xml version="1.0"?><root><a>test</a><b> FAIL</b></root>';
		$qp   = qp($data);
		$rem  = $qp->remove('b');


		$this->assertEquals(' FAIL', $rem->text());
		$this->assertEquals('test', $qp->text());

		// Test for Issue #63
		$qp  = qp($data);
		$rem = $qp->remove('noSuchElement');
		$this->assertEquals(0, count($rem));
	}

	const NESTED_PSEUDO_CLASS_XML = '<?xml version="1.0"?><root><ul><li>1</li><li>2</li><li>3</li></ul><ul><li>4</li></ul><p>a(b)</p><p>a)b</p></root>';

	public function findNestedPseudoClassProvider(): array
	{
		return [
			['li:not(:not(:nth-child(1)))', ['1', '4']],
			['li:not(:not(:eq(0)))', ['1']],
			['li:not(:matches(:nth-child(1)))', ['2', '3']],
			['li:not(:not(:first-child))', ['1', '4']],
			['ul:not(:nth-child(1))', ['4']],
			['li:not(:not(:not(:nth-child(1))))', ['2', '3']],
			['ul:not(:nth-child(2)) li', ['1', '2', '3']],
			['p:contains("a(b)")', ['a(b)']],
			["p:contains('a)b')", ['a)b']],
		];
	}

	/**
	 * @dataProvider findNestedPseudoClassProvider
	 */
	public function testFindWithNestedPseudoClass($selector, $expected)
	{
		$found = qp(self::NESTED_PSEUDO_CLASS_XML)->find($selector);

		$this->assertSame($expected, array_map(function ($node) {
			return $node->textContent;
		}, $found->get()));
	}

	public function removeNestedPseudoClassProvider(): array
	{
		return [
			['li:not(:not(:nth-child(1)))', ['1', '4']],
			['ul:has(li:not(:nth-child(1)))', ['123']],
			['ul:not(:has(li:nth-child(3)))', ['4']],
			['li:not(:not(:first-child))', ['1', '4']],
			['ul:not(:has(li))', []],
			['ul:not(:nth-child(1))', ['4']],
			['li:not(:not(:not(:nth-child(1))))', ['2', '3']],
			['ul:not(:nth-child(2)) li', ['1', '2', '3']],
			['p:contains("a(b)")', ['a(b)']],
			["p:contains('a)b')", ['a)b']],
		];
	}

	/**
	 * @dataProvider removeNestedPseudoClassProvider
	 */
	public function testRemoveWithNestedPseudoClass($selector, $expected)
	{
		$removed = qp(self::NESTED_PSEUDO_CLASS_XML)->remove($selector);

		$this->assertSame($expected, array_map(function ($node) {
			return $node->textContent;
		}, $removed->get()));
	}

	public function testHasClass()
	{
		$file = DATA_FILE;
		$this->assertTrue(qp($file, '#inner-one')->hasClass('innerClass'));

		$file = DATA_FILE;
		$this->assertFalse(qp($file, '#inner-one')->hasClass('noSuchClass'));
	}

	public function testAddClass()
	{
		$file = DATA_FILE;
		$this->assertTrue(qp($file, '#inner-one')->addClass('testClass')->hasClass('testClass'));
	}

	public function testRemoveClass()
	{
		$file = DATA_FILE;
		// The add class tests to make sure that this works with multiple values.
		$this->assertFalse(qp($file, '#inner-one')->removeClass('innerClass')->hasClass('innerClass'));
		$this->assertTrue(qp(
			$file,
			'#inner-one'
		)->addClass('testClass')->removeClass('innerClass')->hasClass('testClass'));
	}

	public function testClassMethodsSplitOnAnyWhitespace()
	{
		// The HTML parsers keep tabs and newlines in attribute values, unlike the XML parser.
		$html = "<html><body><p class=\"one\n\ttwo\">a</p><div class=\"three\tfour\">b</div></body></html>";

		$this->assertTrue(html5qp($html, 'p')->hasClass('one'));
		$this->assertTrue(html5qp($html, 'p')->hasClass('two'));
		$this->assertSame('two', html5qp($html, 'p')->removeClass('one')->attr('class'));
		$this->assertSame('three', html5qp($html, 'div')->removeClass('four')->attr('class'));

		// A class selector with no element name finds them as well.
		$this->assertSame(1, html5qp($html)->find('.one')->count());
		$this->assertSame(1, html5qp($html)->find('.two')->count());
		$this->assertSame(1, html5qp($html)->find('.three.four')->count());
		$this->assertSame(1, html5qp($html, '.four')->count());
	}

	public function testAdd()
	{
		$file = DATA_FILE;
		$this->assertEquals(7, qp($file, 'li')->add('inner')->count());
	}

	public function testEnd()
	{
		$file = DATA_FILE;
		$this->assertEquals(2, qp($file, 'inner')->find('li')->end()->count());
	}

	public function testAndSelf()
	{
		$file = DATA_FILE;
		$this->assertEquals(7, qp($file, 'inner')->find('li')->andSelf()->count());
	}

	public function testChildren()
	{
		$file = DATA_FILE;
		$this->assertEquals(5, qp($file, 'inner')->children()->count());
		foreach (qp($file, 'inner')->children('li') as $kid) {
			$this->assertEquals('li', $kid->tag());
		}
		$this->assertEquals(5, qp($file, 'inner')->children('li')->count());
		$this->assertEquals(1, qp($file, ':root')->children('unary')->count());
	}

	public function testRemoveChildren()
	{
		$file = DATA_FILE;
		$this->assertEquals(0, qp($file, '#inner-one')->removeChildren()->find('li')->count());
	}

	public function testContents()
	{
		$file = DATA_FILE;
		$this->assertGreaterThan(5, qp($file, 'inner')->contents()->count());
		// Two cdata nodes and one element node.
		$this->assertEquals(3, qp($file, '#inner-two')->contents()->count());

		// Issue #51: Under certain recursive conditions, this returns error.
		// Warning: Whitespace is important in the markup beneath.
		$xml = '<html><body><div>Hello
        <div>how are you
          <div>fine thank you
            <div>and you ?</div>
          </div>
        </div>
      </div>
    </body></html>';
		$cr  = $this->contentsRecurse(qp($xml));
		$this->assertEquals(14, count($cr), implode("\n", $cr));
	}

	public function testNS()
	{
		$xml = '<?xml version="1.0"?><root xmlns="foo:bar"><e>test</e></root>';

		$q = qp($xml, "e");

		$this->assertEquals(1, $q->count());

		$this->assertEquals('foo:bar', $q->ns());
	}

	/**
	 * Helper function for testContents().
	 * Based on problem reported in issue 51.
	 */
	private function contentsRecurse($source, &$pack = [])
	{
		//static $i = 0;
		//static $filter = "%d. Node type: %d, Content: '%s'\n";
		$children = $source->contents();
		//$node = $source->get(0);
		$pack[] = 1; //sprintf($filter, ++$i, $node->nodeType, $source->html());

		foreach ($children as $child) {
			$pack += $this->contentsRecurse($child, $pack);
		}

		return $pack;
	}

	public function testSiblings()
	{
		$file = DATA_FILE;
		$this->assertEquals(3, qp($file, '#one')->siblings()->count());
		$this->assertEquals(2, qp($file, 'unary')->siblings('inner')->count());
	}

	public function testHTML()
	{
		$file = DATA_FILE;
		$qp   = qp($file, 'unary');
		$html = '<b>test</b>';
		$this->assertEquals($html, $qp->html($html)->find('b')->html());

		$html = '<html><head><title>foo</title></head><body>bar</body></html>';
		// We expect a DocType to be prepended:
		$this->assertEquals('<!DOCTYPE', substr(qp($html)->html(), 0, 9));

		// Check that HTML is not added to empty finds. Note the # is for a special
		// case.
		$this->assertEquals('', qp($html, '#nonexistant')->html('<p>Hello</p>')->html());
		$this->assertEquals('', qp($html, 'nonexistant')->html('<p>Hello</p>')->html());

		// We expect NULL if the document is empty.
		$this->assertNull(qp()->html());

		// Non-DOMNodes should not be rendered:
		$fn = 'mapCallbackFunction';
		$this->assertNull(qp($file, 'li')->map([$this, $fn])->html());

		// Check html() getter works correctly
		$this->assertSame('<span>Content</span>', qp('<span>Content</span>')->find('span')->html());

		// Check html() gets the first match only
		$this->assertSame('<td>Foo</td>', qp(DATA_HTML_FILE, 'td')->html());

		// Check html() setter works correctly
		$this->assertSame('', qp('<span>Content</span>')->html('')->innerHTML());

		// Check html() setter works on all matches
		$this->assertSame('
    <tr>
        <td>FooBar</td>
    </tr>
    <tr>
        <td>FooBar</td>
    </tr>
', qp(DATA_HTML_FILE, 'td')->html('FooBar')->parent('table')->innerHTML());
	}

	public function testInnerHTML()
	{
		$html = '<html><head></head><body><div id="me">Test<p>Again</p></div></body></html>';

		$this->assertEquals('Test<p>Again</p>', qp($html, '#me')->innerHTML());
	}

	public function testInnerXML()
	{
		$html = '<?xml version="1.0"?><root><div id="me">Test<p>Again1</p></div></root>';
		$test = 'Test<p>Again1</p>';

		$this->assertEquals($test, qp($html, '#me')->innerXML());

		$html = '<?xml version="1.0"?><root><div id="me">Test<p>Again2<br/></p><![CDATA[Hello]]><?pi foo ?></div></root>';
		$test = 'Test<p>Again2<br/></p><![CDATA[Hello]]><?pi foo ?>';

		$this->assertEquals($test, qp($html, '#me')->innerXML());

		$html = '<?xml version="1.0"?><root><div id="me"/></root>';
		$test = '';
		$this->assertEquals($test, qp($html, '#me')->innerXML());

		$html = '<?xml version="1.0"?><root id="me">test</root>';
		$test = 'test';
		$this->assertEquals($test, qp($html, '#me')->innerXML());
	}

	public function testInnerXHTML()
	{
		$html = '<?xml version="1.0"?><html><head></head><body><div id="me">Test<p>Again</p></div></body></html>';

		$this->assertEquals('Test<p>Again</p>', qp($html, '#me')->innerXHTML());

		// Regression for issue #10: Tags should not be unary (e.g. we want <script></script>, not <script/>)
		$xml = '<html><head><title>foo</title></head><body><div id="me">Test<p>Again<br/></p></div></body></html>';
		// Look for a closing </br> tag
		$regex = '/<\/br>/';
		$this->assertMatchesRegularExpression($regex, qp($xml, '#me')->innerXHTML(), 'BR should have a closing tag.');
	}

	public function testXML()
	{
		$file = DATA_FILE;
		$qp   = qp($file, 'unary');
		$xml  = '<b>test</b>';
		$this->assertEquals($xml, $qp->xml($xml)->find('b')->xml());

		$xml = '<html><head><title>foo</title></head><body>bar</body></html>';
		// We expect an XML declaration to be prepended:
		$this->assertEquals('<?xml', substr(qp($xml, 'html')->xml(), 0, 5));

		// We don't want an XM/L declaration if xml(TRUE).
		$xml = '<?xml version="1.0"?><foo/>';
		$this->assertFalse(strpos(qp($xml)->xml(true), '<?xml'));

		// We expect NULL if the document is empty.
		$this->assertNull(qp()->xml());

		// Non-DOMNodes should not be rendered:
		$fn = 'mapCallbackFunction';
		$this->assertNull(qp($file, 'li')->map([$this, $fn])->xml());
	}

	public function testXHTML()
	{
		// throw new Exception();

		$file = DATA_FILE;
		$qp   = qp($file, 'unary');
		$xml  = '<b>test</b>';
		$this->assertEquals($xml, $qp->xml($xml)->find('b')->xhtml());

		$xml = '<html><head><title>foo</title></head><body>bar</body></html>';
		// We expect an XML declaration to be prepended:
		$this->assertEquals('<?xml', substr(qp($xml, 'html')->xhtml(), 0, 5));

		// We don't want an XM/L declaration if xml(TRUE).
		$xml = '<?xml version="1.0"?><foo/>';
		$this->assertFalse(strpos(qp($xml)->xhtml(true), '<?xml'));

		// We expect NULL if the document is empty.
		$this->assertNull(qp()->xhtml());

		// Non-DOMNodes should not be rendered:
		$fn = 'mapCallbackFunction';
		$this->assertNull(qp($file, 'li')->map([$this, $fn])->xhtml());

		// Regression for issue #10: Tags should not be unary (e.g. we want <script></script>, not <script/>)
		$xml = '<html><head><title>foo</title></head>
      <body>
      bar<br/><hr width="100">
      <script></script>
      <script>
      alert("Foo");
      </script>
      <frameset id="fooframeset"></frameset>
      </body></html>';

		$xhtml = qp($xml)->xhtml();

		//throw new Exception($xhtml);

		// Look for a properly formatted BR unary tag:
		$regex = '/<br \/>/';
		$this->assertMatchesRegularExpression($regex, $xhtml, 'BR should have a closing tag.');

		// Look for a properly formatted HR tag:
		$regex = '/<hr width="100" \/>/';
		$this->assertMatchesRegularExpression($regex, $xhtml, 'BR should have a closing tag.');

		// Ensure that script tag is not collapsed:
		$regex = '/<script><\/script>/';
		$this->assertMatchesRegularExpression($regex, $xhtml, 'BR should have a closing tag.');

		// Ensure that frameset tag is not collapsed (it looks like <frame>):
		$regex = '/<frameset id="fooframeset"><\/frameset>/';
		$this->assertMatchesRegularExpression($regex, $xhtml, 'BR should have a closing tag.');

		// Ensure that script gets wrapped in CDATA:
		$find = '/* <![CDATA[ ';
		$this->assertTrue(strpos($xhtml, $find) > 0, 'CDATA section should be escaped.');

		// Regression: Make sure it parses.
		$xhtml = qp('<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd"><html><head></head><body><br /></body></html>')->xhtml();

		qp($xhtml);
	}

	public function testWriteXML()
	{
		$xml = '<?xml version="1.0"?><html><head><title>foo</title></head><body>bar</body></html>';

		$out = $this->capture(function () use ($xml) {
			qp($xml, 'tml')->writeXML();
		});

		// We expect an XML declaration at the top.
		$this->assertEquals('<?xml', substr($out, 0, 5));

		$xml = '<?xml version="1.0"?><html><head><script>
    <!--
    1 < 2;
    -->
    </script>
    <![CDATA[This is CDATA]]>
    <title>foo</title></head><body>bar</body></html>';

		$out = $this->capture(function () use ($xml) {
			qp($xml, 'tml')->writeXML();
		});

		// We expect an XML declaration at the top.
		$this->assertEquals('<?xml', substr($out, 0, 5));

		// Test writing to a file:
		$name = './' . __FUNCTION__ . '.xml';
		qp($xml)->writeXML($name);
		$this->assertTrue(file_exists($name));
		$this->assertTrue(qp($name) instanceof DOMQuery);
		unlink($name);
	}

	public function testWriteXHTML()
	{
		$xml = '<?xml version="1.0"?><html><head><title>foo</title></head><body>bar</body></html>';

		$out = $this->capture(function () use ($xml) {
			qp($xml, 'tml')->writeXHTML();
		});

		// We expect an XML declaration at the top.
		$this->assertEquals('<?xml', substr($out, 0, 5));

		$xml = '<?xml version="1.0"?><html><head><script>
    <!--
    1 < 2;
    -->
    </script>
    <![CDATA[This is CDATA]]>
    <title>foo</title></head><body>bar</body></html>';

		$out = $this->capture(function () use ($xml) {
			qp($xml, 'html')->writeXHTML();
		});

		// We expect an XML declaration at the top.
		$this->assertEquals('<?xml', substr($out, 0, 5));

		// Test writing to a file:
		$name = './' . __FUNCTION__ . '.xml';
		qp($xml)->writeXHTML($name);
		$this->assertTrue(file_exists($name));
		$this->assertTrue(qp($name) instanceof DOMQuery);
		unlink($name);

		// Regression for issue #10 (keep closing tags in XHTML)
		$xhtml = '<?xml version="1.0"?><html><head><title>foo</title><script></script><br/></head><body>bar</body></html>';
		$out = $this->capture(function () use ($xhtml) {
			qp($xhtml, 'html')->writeXHTML();
		});

		$pattern = '/<\/script>/';
		$this->assertMatchesRegularExpression($pattern, $out, 'Should be closing script tag.');

		$pattern = '/<\/br>/';
		$this->assertMatchesRegularExpression($pattern, $out, 'Should be closing br tag.');
	}

	public function testFailWriteXML()
	{
		$this->expectException(IOException::class);

		qp()->writeXML('./test/no-writing.xml');
	}

	public function testFailWriteXMLReportsWarning()
	{
		$this->expectException(IOException::class);
		// PHP 8.6 dropped the call's arguments from warnings: "DOMDocument::save(): ...".
		$this->expectExceptionMessageMatches('/DOMDocument::save\\((?:\\.\\/test\\/no-writing\\.xml)?\\): [Ff]ailed to open stream/');
		$this->expectExceptionCode(E_WARNING);

		qp()->writeXML('./test/no-writing.xml');
	}

	public function testFailWriteXHTML()
	{
		$this->expectException(IOException::class);

		qp()->writeXHTML('./test/no-writing.xml');
	}

	public function testFailWriteHTML()
	{
		$this->expectException(IOException::class);

		htmlqp('<html><body><p>bar</p></body></html>')->writeHTML('./test/no-writing.html');
	}

	public function testFailWriteHTML5()
	{
		$this->expectException(IOException::class);

		html5qp('<html><body>bar</body></html>')->writeHTML5('./test/no-writing.html');
	}

	public function throwingCallProvider(): array
	{
		$url = ThrowingStreamWrapper::PROTOCOL . '://out';

		return [
			'writeXML'          => [function () use ($url) {
				qp('<?xml version="1.0"?><foo/>')->writeXML($url);
			}],
			'writeHTML'         => [function () use ($url) {
				htmlqp('<p>bar</p>')->writeHTML($url);
			}],
			'writeHTML5'        => [function () use ($url) {
				html5qp('<p>bar</p>')->writeHTML5($url);
			}],
			'load with context' => [function () use ($url) {
				qp($url . '.xml', null, ['context' => stream_context_create()]);
			}],
		];
	}

	/**
	 * A throwable QueryPath does not convert must not leave its error handler installed.
	 *
	 * @dataProvider throwingCallProvider
	 *
	 * @param callable $callback
	 */
	public function testErrorHandlerRestoredAfterForeignThrowable(callable $callback)
	{
		$sentinel = function () {
			return false;
		};

		stream_wrapper_register(ThrowingStreamWrapper::PROTOCOL, ThrowingStreamWrapper::class);
		set_error_handler($sentinel);
		try {
			$callback();
			$this->fail('Expected a RuntimeException.');
		} catch (RuntimeException $e) {
			$current = set_error_handler(null);
			restore_error_handler();
		} finally {
			restore_error_handler();
			stream_wrapper_unregister(ThrowingStreamWrapper::PROTOCOL);
		}

		$this->assertSame($sentinel, $current);
	}

	public function testWriteHTML5()
	{
		$qp = html5qp('<html><body>bar</body></html>');

		// Writing to stdout returns the DOMQuery, so it can be chained.
		$out = $this->capture(function () use ($qp) {
			$this->assertSame($qp, $qp->writeHTML5());
		});
		$this->assertStringContainsString('<body>bar</body>', $out);

		// Writing to a file returns the DOMQuery as well.
		$name = './' . __FUNCTION__ . '.html';
		$this->assertSame($qp, $qp->writeHTML5($name));
		$this->assertStringContainsString('<body>bar</body>', file_get_contents($name));
		unlink($name);
	}

	public function testWriteHTML()
	{
		$xml = '<html><head><title>foo</title></head><body>bar</body></html>';

		$out = $this->capture(function () use ($xml) {
			qp($xml, 'tml')->writeHTML();
		});

		// We expect a doctype declaration at the top.
		$this->assertEquals('<!DOC', substr($out, 0, 5));

		$xml = '<html><head><title>foo</title>
    <script><!--
    var foo = 1 < 5;
    --></script>
    </head><body>bar</body></html>';

		$out = $this->capture(function () use ($xml) {
			qp($xml, 'tml')->writeHTML();
		});

		// We expect a doctype declaration at the top.
		$this->assertEquals('<!DOC', substr($out, 0, 5));

		$xml = '<html><head><title>foo</title>
    <script><![CDATA[
    var foo = 1 < 5;
    ]]></script>
    </head><body>bar</body></html>';

		$out = $this->capture(function () use ($xml) {
			qp($xml, 'tml')->writeHTML();
		});

		// We expect a doctype declaration at the top.
		$this->assertEquals('<!DOC', substr($out, 0, 5));

		// Test writing to a file:
		$name = './' . __FUNCTION__ . '.html';
		qp($xml)->writeXML($name);
		$this->assertTrue(file_exists($name));
		$this->assertTrue(qp($name) instanceof DOMQuery);
		unlink($name);
	}

	public function testText()
	{
		$xml = '<?xml version="1.0"?><root><div>Text A</div><div>Text B</div></root>';
		$this->assertEquals('Text AText B', qp($xml)->text());
		$this->assertEquals('Foo', qp($xml, 'div')->eq(0)->text('Foo')->text());
		$this->assertEquals('BarBar', qp($xml, 'div')->text('Bar')->text());
	}

	public function testTextAfter()
	{
		$xml = '<?xml version="1.0"?><root><br/>After<foo/><br/>After2<div/>After3</root>';
		$this->assertEquals('AfterAfter2', qp($xml, 'br')->textAfter());
		$this->assertEquals('Blarg', qp($xml, 'foo')->textAfter('Blarg')->top('foo')->textAfter());
	}

	public function testTextBefore()
	{
		$xml = '<?xml version="1.0"?><root>Before<br/><foo/>Before2<br/>Before3<div/></root>';
		$this->assertEquals('BeforeBefore2', qp($xml, 'br')->textBefore());
		$this->assertEquals('Blarg', qp($xml, 'foo')->textBefore('Blarg')->top('foo')->textBefore());
	}

	public function testTextImplode()
	{
		$xml = '<?xml version="1.0"?><root><div>Text A</div><div>Text B</div></root>';
		$this->assertEquals('Text A, Text B', qp($xml, 'div')->textImplode());
		$this->assertEquals('Text A--Text B', qp($xml, 'div')->textImplode('--'));

		$xml = '<?xml version="1.0"?><root><div>Text A </div><div>Text B</div></root>';
		$this->assertEquals('Text A , Text B', qp($xml, 'div')->textImplode());

		$xml = '<?xml version="1.0"?><root><div>Text A </div>
    <div>
    </div><div>Text B</div></root>';
		$this->assertEquals('Text A , Text B', qp($xml, 'div')->textImplode(', ', true));

		// Test with empties
		$xml = '<?xml version="1.0"?><root><div>Text A</div><div> </div><div>Text B</div></root>';
		$this->assertEquals('Text A- -Text B', qp($xml, 'div')->textImplode('-', false));
	}

	public function testChildrenText()
	{
		$xml = '<?xml version="1.0"?><root><wrapper>
    NOT ME!
    <div>Text A </div>
    <div>
    </div><div>Text B</div></wrapper></root>';
		$this->assertEquals('Text A , Text B', qp($xml, 'div')->childrenText(', '), 'Just inner text.');
	}

	public function testNext()
	{
		$file = DATA_FILE;
		$this->assertEquals('inner', qp($file, 'unary')->next()->tag());
		$this->assertEquals('foot', qp($file, 'inner')->next()->eq(1)->tag());

		$this->assertEquals('foot', qp($file, 'unary')->next('foot')->tag());

		// Regression test for issue eabrand identified:

		$qp = qp(QueryPath::HTML_STUB, 'body')->append('<div></div><p>Hello</p><p>Goodbye</p>')
											  ->children('p')
											  ->after('<p>new paragraph</p>');

		$testarray = ['new paragraph', 'Goodbye', 'new paragraph'];

		//throw new Exception($qp->top()->xml());

		$qp = $qp->top('p:first-of-type');
		$this->assertEquals('Hello', $qp->text(), "Test First P " . $qp->top()->html());
		$i = 0;
		while ($qp->next('p')->html() != null) {
			$qp = $qp->next('p');
			$this->assertEquals(1, count($qp));
			$this->assertEquals($testarray[$i], $qp->text(), $i . " didn't match " . $qp->top()->xml());
			$i++;
		}
		$this->assertEquals(3, $i);
		//    $this->assertEquals('new paragraph', $qp->next()->text(), "Test Newly Added P");
		//    $this->assertEquals('Goodbye', $qp->next()->text(), "Test third P");
		//    $this->assertEquals('new paragraph', $qp->next()->text(), "Test Other Newly Added P");
	}

	public function testPrev()
	{
		$file = DATA_FILE;
		$this->assertEquals('head', qp($file, 'unary')->prev()->tag());
		$this->assertEquals('inner', qp($file, 'inner')->prev()->eq(1)->tag());
		$this->assertEquals('head', qp($file, 'foot')->prev('head')->tag());
	}

	public function testNextAll()
	{
		$file = DATA_FILE;
		$this->assertEquals(3, qp($file, '#one')->nextAll()->count());
		$this->assertEquals(2, qp($file, 'unary')->nextAll('inner')->count());
	}

	public function testPrevAll()
	{
		$file = DATA_FILE;
		$this->assertEquals(3, qp($file, '#four')->prevAll()->count());
		$this->assertEquals(2, qp($file, 'foot')->prevAll('inner')->count());
	}

	public function testNextAllAndPrevAllFromOverlappingStarts()
	{
		$xml   = '<?xml version="1.0"?><r><a/><b/>text<c/><d/><e/></r>';
		$names = function ($query) {
			return implode(',', array_map(function ($node) {
				return $node->tagName;
			}, $query->get()));
		};

		$this->assertSame('c,d,e', $names(qp($xml, 'b')->add('d')->nextAll()));
		$this->assertSame('c,d,e', $names(qp($xml, 'd')->add('b')->nextAll()));
		$this->assertSame('c,b,a', $names(qp($xml, 'b')->add('d')->prevAll()));
		$this->assertSame('c,b,a', $names(qp($xml, 'd')->add('b')->prevAll()));
	}

	public function testParent()
	{
		$file = DATA_FILE;
		$this->assertEquals('root', qp($file, 'unary')->parent()->tag());
		$this->assertEquals('root', qp($file, 'li')->parent('root')->tag());
		$this->assertEquals(2, qp($file, 'li')->parent()->count());
		$this->assertEquals(0, qp(DATA_HTML_FILE, 'html')->parent()->count());
		$this->assertEquals(2, qp(DATA_HTML_FILE, 'table')->parents()->count());
	}

	public function testClosest()
	{
		$file = DATA_FILE;
		$this->assertEquals('root', qp($file, 'li')->parent('root')->tag());

		$xml = '<?xml version="1.0"?>
    <root>
      <a class="foo">
        <b/>
      </a>
      <b class="foo"/>
    </root>';
		$this->assertEquals(2, qp($xml, 'b')->closest('.foo')->count());
	}

	public function testParents()
	{
		$file = DATA_FILE;

		// Three: two inners and a root.
		$this->assertEquals(3, qp($file, 'li')->parents()->count());
		$this->assertEquals('root', qp($file, 'li')->parents('root')->tag());
	}

	public function testCloneAll()
	{
		$file = DATA_FILE;
		// Shallow test
		$qp  = qp($file, 'unary');
		$one = $qp->get(0);
		$two = $qp->cloneAll()->get(0);
		$this->assertTrue($one !== $two);
		$this->assertEquals('unary', $two->tagName);

		// Deep test: make sure children are also cloned.
		$qp  = qp($file, 'inner');
		$one = $qp->find('li')->get(0);
		/** @var DOMElement $two */
		$two = $qp->top('inner')->cloneAll()->findInPlace('li')->get(0);
		$this->assertInstanceOf(DOMElement::class, $two);
		$this->assertNotSame($one, $two);
	}

	public function testBranch()
	{
		$qp     = qp(QueryPath::HTML_STUB);
		$branch = $qp->branch();
		$branch->top('title')->text('Title');
		$qp->top('title')->text('FOOOOO')->top();
		$qp->find('body')->text('This is the body');

		$this->assertEquals($qp->top('title')->text(), $branch->top('title')->text(), $branch->top()->html());

		$qp     = qp(QueryPath::HTML_STUB);
		$branch = $qp->branch('title');
		$branch->find('title')->text('Title');
		$qp->find('body')->text('This is the body');
		$this->assertEquals($qp->top()->find('title')->text(), $branch->text());
	}

	public function testXpath()
	{
		$file = DATA_FILE;

		$this->assertEquals('head', qp($file)->xpath("//*[@id='head']")->tag());
	}

	public function test__clone()
	{
		$file = DATA_FILE;

		$qp  = qp($file, 'inner:first-of-type');
		$qp2 = clone $qp;
		$this->assertFalse($qp === $qp2);
		$qp2->findInPlace('li')->attr('foo', 'bar');
		$this->assertEquals('', $qp->find('li')->attr('foo'));
		$this->assertEquals('bar', $qp2->attr('foo'), $qp2->top()->xml());
	}

	public function testStub()
	{
		$this->assertEquals(1, qp(QueryPath::HTML_STUB)->find('title')->count());
	}

	public function testIterator()
	{

		$qp = qp(QueryPath::HTML_STUB, 'body')->append('<li/><li/><li/><li/>');

		$this->assertEquals(4, $qp->find('li')->count());
		$i = 0;
		foreach ($qp->find('li') as $li) {
			++$i;
			$li->text('foo');
		}
		$this->assertEquals(4, $i);
		$this->assertEquals('foofoofoofoo', $qp->top()->find('li')->text());
	}

	public function testModeratelySizedDocument()
	{

		$this->assertEquals(1, qp(MEDIUM_FILE)->count());

		$contents = file_get_contents(MEDIUM_FILE);
		$this->assertEquals(1, qp($contents)->count());
	}

	/**
	 * @deprecated
	 */
	public function testSize()
	{
		$file = DATA_FILE;
		$qp   = qp($file, 'li');
		$this->assertEquals(5, $qp->count());
	}

	public function testCount()
	{
		$file = DATA_FILE;
		$qp   = qp($file, 'li');
		$this->assertEquals(5, $qp->count());

		// Test that this is exposed to PHP's Countable logic.
		$this->assertEquals(5, count(qp($file, 'li')));
	}

	public function testLength()
	{

		// Test that the length attribute works exactly the same as size.
		$file = DATA_FILE;
		$qp   = qp($file, 'li');
		$this->assertEquals(5, $qp->length);
	}

	public function testDocument()
	{
		$file = DATA_FILE;
		$doc1 = new DOMDocument('1.0');
		$doc1->load($file);
		$qp = qp($doc1);

		$this->assertEquals($doc1, $qp->document());

		// Ensure that adding to the DOMDocument is accessible to QP:
		$ele = $doc1->createElement('testDocument');
		$doc1->documentElement->appendChild($ele);

		$this->assertEquals(1, $qp->find('testDocument')->count());
	}

	/*
	public function test__get() {
	  // Test that other properties are not interferred with by __get().
	  $file = DATA_FILE;
	  $options = array('QueryPath_class' => 'QueryPathExtended');
	  $foo = qp($file,'li', $options)->foo;

	  $this->assertEquals('bar', $foo);
	}
	*/

	/**
	 * @  expectedException \QueryPath\Exception
	 */
	/*
	public function testFailed__get() {
	 // This should generate an error because 'last' is protected.
	 qp(DATA_FILE)->last;
	}
	*/

	public function testDetach()
	{
		$file   = DATA_FILE;
		$qp     = qp($file, 'li');
		$start  = $qp->count();
		$finish = $qp->detach()->count();
		$this->assertEquals($start, $finish);
		$this->assertEquals(0, $qp->find(':root li')->count());
	}

	public function testAttach()
	{
		$file   = DATA_FILE;
		$qp     = qp($file, 'li');
		$start  = $qp->count();
		$finish = $qp->detach()->count();
		$dest   = qp('<?xml version="1.0"?><root><dest/></root>', 'dest');
		$qp     = $qp->attach($dest);
		$this->assertEquals(5, $dest->find(':root li')->count());
	}

	public function testDetachWithSelector()
	{
		$xml = '<?xml version="1.0"?><root><p><i>a</i><b>x</b></p><p><i>b</i></p><i>c</i></root>';
		$qp  = qp($xml, 'p');

		$detached = $qp->detach('i');

		$this->assertSame(2, $detached->count());
		$this->assertSame('i', $detached->tag());
		$this->assertSame('ab', $detached->text());
		$this->assertNull($detached->get(0)->parentNode);

		$this->assertSame(2, $qp->count());
		$this->assertSame('p', $qp->tag());
		$this->assertSame(2, $qp->top('p')->count());
		$this->assertSame(1, $qp->top('b')->count());
		$this->assertSame('c', $qp->top('i')->text());

		$this->assertSame(2, $detached->end()->count());
		$this->assertSame('p', $detached->tag());
	}

	public function testDetachWithSelectorAgreesWithRemove()
	{
		$xml = '<?xml version="1.0"?><root><p><i>a</i><b>x</b></p><p><i>b</i></p><i>c</i></root>';

		foreach (['i', 'p > i', 'noSuchElement', 'p', '*'] as $selector) {
			$removeQp = qp($xml, 'p');
			$removed  = $removeQp->remove($selector);
			$detachQp = qp($xml, 'p');
			$detached = $detachQp->detach($selector);

			$this->assertSame($removed->count(), $detached->count(), $selector);
			$this->assertSame($removeQp->top()->xml(), $detachQp->top()->xml(), $selector);
		}
	}

	public function testAttachAfterDetachWithSelector()
	{
		$qp = qp('<?xml version="1.0"?><root><p><i>a</i></p><p><i>b</i></p></root>', 'p');
		$qp->detach('i');

		$dest = qp('<?xml version="1.0"?><root><dest/></root>', 'dest');
		$qp->attach($dest);

		$this->assertSame(2, $dest->find('i')->count());
		$this->assertSame(2, $qp->top('p')->count());
	}

	public function testEmptyElement()
	{
		$file = DATA_FILE;
		$this->assertEquals(0, qp($file, '#inner-two')->emptyElement()->find('li')->count());
		$this->assertEquals('<inner id="inner-two"/>', qp($file, '#inner-two')->emptyElement()->html());

		// Make sure text children get wiped out, too.
		$this->assertEquals('', qp($file, 'foot')->emptyElement()->text());
	}

	public function testHas()
	{
		$file = DATA_FILE;

		// Test with DOMNode object
		$qp       = qp($file, 'foot');
		$selector = $qp->get(0);
		$qp       = $qp->top('root')->has($selector);

		// This should have one element named 'root'.
		$this->assertEquals(1, $qp->count(), 'One element is a parent of foot');
		$this->assertEquals('root', $qp->tag(), 'Root has foot.');

		// Test with CSS selector
		$qp = qp($file, 'root')->has('foot');

		// This should have one element named 'root'.
		$this->assertEquals(1, $qp->count(), 'One element is a parent of foot');
		$this->assertEquals('root', $qp->tag(), 'Root has foot.');

		// Test multiple matches.
		$qp = qp($file, '#docRoot, #inner-two')->has('#five');
		$this->assertEquals(2, $qp->count(), 'Two elements are parents of #five');
		$this->assertEquals('inner', $qp->get(0)->tagName, 'Inner has li.');

		/*
		$this->assertEquals(qp($file, '#one')->children()->get(), qp($file, '#inner-one')->has($selector)->get(), "Both should be empty/false");
		$qp = qp($file, 'root')->children("inner");
		$selector = qp($file, '#two');
		$this->assertNotEquals(qp($file, '#head'), qp($file, '#inner-one')->has($selector));
		$this->assertEquals(qp($file, 'root'), qp($file, 'root')->has($selector), "Should both have 1 element - root");
		*/
	}

	public function testNextUntil()
	{
		$file = DATA_FILE;
		$this->assertEquals(3, qp($file, '#one')->nextUntil()->count());
		$this->assertEquals(2, qp($file, 'li')->nextUntil('#three')->count());
	}

	public function testPrevUntil()
	{
		$file = DATA_FILE;
		$this->assertEquals(3, qp($file, '#four')->prevUntil()->count());
		$this->assertEquals(2, qp($file, 'foot')->prevUntil('unary')->count());
	}

	public function testEven()
	{
		$file = DATA_FILE;
		$this->assertEquals(1, qp($file, 'inner')->even()->count());
		$this->assertEquals(2, qp($file, 'li')->even()->count());
	}

	public function testOdd()
	{
		$file = DATA_FILE;
		$this->assertEquals(1, qp($file, 'inner')->odd()->count());
		$this->assertEquals(3, qp($file, 'li')->odd()->count());
	}

	public function testFirst()
	{
		$file = DATA_FILE;
		$this->assertEquals(1, qp($file, 'inner')->first()->count());
		$this->assertEquals(1, qp($file, 'li')->first()->count());
		$this->assertEquals("Hello", qp($file, 'li')->first()->text());
	}

	public function testFirstChild()
	{
		$file = DATA_FILE;
		$this->assertEquals(1, qp($file, '#inner-one')->firstChild()->count());
		$this->assertEquals("Hello", qp($file, '#inner-one')->firstChild()->text());
	}

	public function testFirstChildReturnsOneChildPerMatch()
	{
		$xml = '<?xml version="1.0"?><root><p/><p>text only</p><p>text <i>a</i><i>b</i></p><p><!-- c --><i>c</i></p></root>';

		$this->assertSame('a,c', qp($xml, 'p')->firstChild()->textImplode(','));
	}

	public function testLast()
	{
		$file = DATA_FILE;
		$this->assertEquals(1, qp($file, 'inner')->last()->count());
		$this->assertEquals(1, qp($file, 'li')->last()->count());
		$this->assertEquals('', qp($file, 'li')->last()->text());
	}

	public function testLastChild()
	{
		$file = DATA_FILE;
		$this->assertEquals(1, qp($file, '#inner-one')->lastChild()->count());
		$this->assertEquals("Last", qp($file, '#inner-one')->lastChild()->text());
	}

	public function testParentsUntil()
	{
		$file = DATA_FILE;

		// Three: two inners and a root.
		$this->assertEquals(3, qp($file, 'li')->parentsUntil()->count());
		$this->assertEquals(2, qp($file, 'li')->parentsUntil('root')->count());
	}

	public function testParentsUntilOutsideTheDocument()
	{
		$doc    = qp('<?xml version="1.0"?><root/>')->get(0)->ownerDocument;
		$parent = $doc->createElement('parent');
		$child  = $parent->appendChild($doc->createElement('child'));

		$this->assertSame('parent', qp($child)->parentsUntil('root')->tag());
		$this->assertSame('parent', qp($child)->parentsUntil()->tag());
	}

	public function testUntilWalksFromElementsOnEachOthersPath()
	{
		$xml = '<?xml version="1.0"?><r><x><y><z/></y></x><a/><b/><c/><stop/><e/><f/></r>';

		$tagsOf = function ($qp) {
			$tags = [];
			foreach ($qp->get() as $node) {
				$tags[] = $node->tagName;
			}
			sort($tags);

			return $tags;
		};

		$this->assertSame(['b', 'c', 'f'], $tagsOf(qp($xml, 'a, b, e')->nextUntil('stop')));
		$this->assertSame(['a', 'b', 'e'], $tagsOf(qp($xml, 'c, f')->prevUntil('stop, x')));
		$this->assertSame(['x', 'y'], $tagsOf(qp($xml, 'z, y')->parentsUntil('r')));
	}

	public function testTraversalTreatsAnEmptySelectorAsNone()
	{
		$xml = '<?xml version="1.0"?><r><a/><b/><c/></r>';

		$this->assertSame('c', qp($xml, 'b')->nextUntil('')->tag());
		$this->assertSame('a', qp($xml, 'b')->prevUntil('')->tag());
		$this->assertSame('r', qp($xml, 'b')->parentsUntil('')->tag());
		$this->assertSame('c', qp($xml, 'b')->next('')->tag());
		$this->assertSame('a', qp($xml, 'b')->prev('')->tag());
		$this->assertSame('r', qp($xml, 'b')->parent('')->tag());
		$this->assertCount(0, qp($xml, 'b')->closest(''));
	}

	public function testSort()
	{
		$xml = '<?xml version="1.0"?><r><s/><i>1</i><i>5</i><i>2</i><i>1</i><e/></r>';

		// Canary.
		$qp     = qp($xml, 'i');
		$expect = [1, 5, 2, 1];
		foreach ($qp as $item) {
			$this->assertEquals(array_shift($expect), $item->text());
		}

		// Test simple ordering.
		$comp   = function (DOMNode $a, DOMNode $b) {
			if ($a->textContent == $b->textContent) {
				return 0;
			}

			return $a->textContent > $b->textContent ? 1 : -1;
		};
		$qp     = qp($xml, 'i')->sort($comp);
		$expect = [1, 1, 2, 5];
		foreach ($qp as $item) {
			$this->assertEquals(array_shift($expect), $item->text());
		}

		$comp   = function (DOMNode $a, DOMNode $b) {
			$qpa = qp($a);
			$qpb = qp($b);

			if ($qpa->text() == $qpb->text()) {
				return 0;
			}

			return $qpa->text() > $qpb->text() ? 1 : -1;
		};
		$qp     = qp($xml, 'i')->sort($comp);
		$expect = [1, 1, 2, 5];
		foreach ($qp as $item) {
			$this->assertEquals(array_shift($expect), $item->text());
		}

		// Test DOM re-ordering
		$comp   = function (DOMNode $a, DOMNode $b) {
			if ($a->textContent == $b->textContent) {
				return 0;
			}

			return $a->textContent > $b->textContent ? 1 : -1;
		};
		$qp     = qp($xml, 'i')->sort($comp, true);
		$expect = [1, 1, 2, 5];
		foreach ($qp as $item) {
			$this->assertEquals(array_shift($expect), $item->text());
		}
		$res        = $qp->top()->xml();
		$expect_xml = '<?xml version="1.0"?><r><s/><i>1</i><i>1</i><i>2</i><i>5</i><e/></r>';
		$this->assertXmlStringEqualsXmlString($expect_xml, $res);
	}

	/**
	 * Regression test for issue #14.
	 */
	public function testRegressionFindOptimizations()
	{
		$xml = '<?xml version="1.0"?><root>
      <item id="outside">
        <item>
          <item id="inside">Test</item>
        </item>
      </item>
    </root>';

		// From inside, should not be able to find outside.
		$this->assertEquals(0, qp($xml, '#inside')->find('#outside')->count());

		$xml = '<?xml version="1.0"?><root>
      <item class="outside">
        <item>
          <item class="inside">Test</item>
        </item>
      </item>
    </root>';
		// From inside, should not be able to find outside.
		$this->assertEquals(0, qp($xml, '.inside')->find('.outside')->count());
	}

	public function testDataURL()
	{

		$text = 'Hi!'; // Base-64 encoded value would be SGkh
		$xml  = '<?xml version="1.0"?><root><item/></root>';

		$qp = qp($xml, 'item')->dataURL('secret', $text, 'text/plain');

		$this->assertEquals(1, $qp->top('item[secret]')->count(), 'One attr should be added.');

		$this->assertEquals('data:text/plain;base64,SGkh', $qp->attr('secret'), 'Attr value should be data URL.');

		$result = $qp->dataURL('secret');
		$this->assertEquals(2, count($result), 'Should return two-array.');
		$this->assertEquals($text, $result['data'], 'Should return original data, decoded.');
		$this->assertEquals('text/plain', $result['mime'], 'Should return the original MIME');
	}

	public function testDataURLRoundTripsMimeTypesWithPunctuation()
	{
		$xml = '<?xml version="1.0"?><root><item/></root>';
		$qp  = qp($xml, 'item');

		// The default MIME type, written when none is given.
		$qp->dataURL('secret', 'Hi!');
		$this->assertSame(['mime' => 'application/octet-stream', 'data' => 'Hi!'], $qp->dataURL('secret'));

		$qp->dataURL('secret', '<svg/>', 'image/svg+xml');
		$this->assertSame(['mime' => 'image/svg+xml', 'data' => '<svg/>'], $qp->dataURL('secret'));

		$qp->dataURL('secret', '{}', 'application/vnd.api+json');
		$this->assertSame(['mime' => 'application/vnd.api+json', 'data' => '{}'], $qp->dataURL('secret'));
	}

	public function testEncodeDataURL()
	{
		$data = QueryPath::encodeDataURL('Hi!', 'text/plain');
		$this->assertEquals('data:text/plain;base64,SGkh', $data);
	}
}

/**
 * A simple mock for testing qp()'s abstract factory.
 *
 * @ingroup querypath_tests
 */
class QueryPathExtended extends DOMQuery
{

	public $foo = 'bar';

	public function foonator()
	{
		return true;
	}
}
