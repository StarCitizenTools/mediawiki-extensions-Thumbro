<?php
declare( strict_types=1 );

namespace MediaWiki\Extension\Thumbro\Tests\Integration\Parser;

use Generator;
use MediaWiki\Extension\Thumbro\Tests\TransformLaterJpegHandler;
use MediaWiki\Tests\Common\Parser\ParserTestRunner;
use MediaWiki\Tests\Common\Parser\PhpunitTestRecorder;
use MediaWikiCoversValidator;
use MediaWikiIntegrationTestCase;
use PHPUnit\Framework\TestCase;
use TestUserRegistry;
use Wikimedia\Parsoid\ParserTests\Test as ParserTest;
use Wikimedia\Parsoid\ParserTests\TestFileReader;
use Wikimedia\Parsoid\ParserTests\TestMode as ParserTestMode;
use Wikimedia\ScopedCallback;

/**
 * Runs crawlerAnchor.txt through core's parser test runner, in every mode the file allows.
 * Besides wikitext to HTML for both parsers, Parsoid's round-trip modes (wt2wt, html2wt,
 * html2html, selser) check that the crawler anchor in Parsoid's HTML never changes the
 * wikitext it serializes back to.
 *
 * The runner gives every file a mock media handler, so JPEG files get
 * TransformLaterJpegHandler here, for the whole class. The test file stays out of
 * tests/parser: core's own parser test suites read every file there, with the mock
 * handlers, and would fail on the Thumbro markup.
 *
 * The rest follows what core does for an extension's parser test files (ParserTestFileTrait).
 * Core's version only runs from core's
 * phpunit.xml suites, not when PHPUnit is given this extension's path, as CI does.
 *
 * @group large
 * @group Database
 * @group Parser
 * @group ParserTests
 * @covers \MediaWiki\Extension\Thumbro\Parsoid\CrawlerAnchorProcessor
 * @covers \MediaWiki\Extension\Thumbro\ThumbroThumbnailImage
 */
class CrawlerAnchorParserTest extends TestCase {
	use MediaWikiCoversValidator;

	private const string FILE = __DIR__ . '/crawlerAnchor.txt';

	/**
	 * Optional features that add to the media HTML (srcset, loading="lazy", SVGs served as SVG),
	 * switched off so the expected output holds only what the tests are about.
	 */
	private const array SETTINGS = [
		'wgResponsiveImages' => false,
		'wgNativeImageLazyLoading' => false,
		'wgSVGNativeRendering' => false,
	];

	private static ?TestFileReader $fileInfo = null;
	private static ?PhpunitTestRecorder $recorder = null;
	private static ?ParserTestRunner $runner = null;
	private static ?ScopedCallback $teardown = null;
	private static array $savedGlobals = [];

	private static function fileInfo(): TestFileReader {
		self::$fileInfo ??= TestFileReader::read( self::FILE );
		return self::$fileInfo;
	}

	private static function runner(): ParserTestRunner {
		if ( self::$runner === null ) {
			self::$recorder = new PhpunitTestRecorder();
			// Selser edits generated from the DOM can't be listed before the tests run; the
			// selser-auto-composite mode below runs them inside a single test instead.
			self::$runner = new ParserTestRunner( self::$recorder, [ 'numchanges' => 0 ] );
		}
		return self::$runner;
	}

	public static function provideParse(): Generator {
		$fileInfo = self::fileInfo();
		$runner = self::runner();
		$name = static fn ( ParserTest $test, ParserTestMode $mode ): string =>
			"{$test->testName} [$mode]";

		$legacy = new ParserTestMode( 'legacy' );
		foreach ( $fileInfo->testCases as $test ) {
			yield $name( $test, $legacy ) => [ $test, $legacy ];
		}

		$validModes = $runner->computeValidTestModes(
			$runner->getRequestedTestModes(), $fileInfo->fileOptions
		);
		$runnerOptions = $runner->getOptions();
		foreach ( $fileInfo->testCases as $test ) {
			$modes = $test->computeTestModes( $validModes );
			$cases = [];
			$test->testAllModes(
				$modes,
				$runnerOptions,
				static function ( ParserTest $t, string $modeName ) use ( $test, $name, &$cases ): void {
					// Without a change tree, a selser test is one of the generated edits.
					if ( $modeName === 'selser' && $t->changetree === null ) {
						return;
					}
					// $t may be a clone of $test.
					$t->knownFailures = &$test->knownFailures;
					$mode = new ParserTestMode( $modeName, $t->changetree );
					$cases[$name( $t, $mode )] = [ $t, $mode ];
				}
			);
			yield from $cases;

			if ( in_array( 'selser', $modes, true ) ) {
				$mode = new ParserTestMode( 'selser-auto-composite', $runnerOptions['changetree'] ?? null );
				yield $name( $test, $mode ) => [ $test, $mode ];
			}
		}
	}

	public static function setUpBeforeClass(): void {
		parent::setUpBeforeClass();

		// As core does before parser tests: drop the test database other test classes leave
		// behind, and their test users with it.
		MediaWikiIntegrationTestCase::teardownTestDB();
		TestUserRegistry::clear();

		// The runner reads wgParserTestMediaHandlers when its media handler factory is first
		// used, after staticSetup().
		$settings = self::SETTINGS + [
			'wgParserTestMediaHandlers' => [
				'image/jpeg' => TransformLaterJpegHandler::class,
			] + $GLOBALS['wgParserTestMediaHandlers'],
		];
		foreach ( $settings as $name => $value ) {
			self::$savedGlobals[$name] = $GLOBALS[$name];
			$GLOBALS[$name] = $value;
		}

		$runner = self::runner();
		$teardown = $runner->setupDatabase();
		$teardown = $runner->staticSetup( $teardown );
		$teardown = $runner->setupUploads( $teardown );
		self::$teardown = $runner->addArticles( self::fileInfo()->articles, $teardown );
	}

	public static function tearDownAfterClass(): void {
		if ( self::$teardown !== null ) {
			ScopedCallback::consume( self::$teardown );
			self::$teardown = null;
		}
		foreach ( self::$savedGlobals as $name => $value ) {
			$GLOBALS[$name] = $value;
		}
		self::$savedGlobals = [];
		TestUserRegistry::clear();
		parent::tearDownAfterClass();
	}

	/**
	 * @dataProvider provideParse
	 */
	public function testParse( ParserTest $test, ParserTestMode $mode ): void {
		$runner = self::runner();
		$skip = $runner->getFileSkipMessage( $mode->isLegacy(), self::fileInfo()->fileOptions, self::FILE )
			?? $runner->getTestSkipMessage( $test, $mode->isLegacy() );
		if ( $skip !== null ) {
			$this->markTestSkipped( $skip );
		}

		self::$recorder->setTestCase( $this );
		$result = $runner->runTest( $test, $mode );
		$this->assertEquals( $result->expected, $result->actual );
	}
}
