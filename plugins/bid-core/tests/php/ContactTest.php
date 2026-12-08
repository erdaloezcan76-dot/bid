<?php
/**
 * Tests für Impressumsangaben und geschützte Kontaktdaten.
 *
 * @package BrauchIchDoch\Core\Tests
 */

declare(strict_types=1);

namespace BrauchIchDoch\Core\Tests;

use Brain\Monkey;
use Brain\Monkey\Functions;
use BrauchIchDoch\Core\Legal\Contact;
use BrauchIchDoch\Core\Legal\ContactForm;
use PHPUnit\Framework\TestCase;

/**
 * Verschlüsselung, Kurzcode, Pflichtfelder, Bereinigung und Inhaltsfilter.
 */
final class ContactTest extends TestCase {

	/**
	 * Gespeicherte Angaben für die Tests (frei erfunden).
	 *
	 * @var array<string, string>
	 */
	private array $stored = array();

	/**
	 * Brain Monkey starten.
	 */
	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\stubTranslationFunctions();
		Functions\stubEscapeFunctions();
		Functions\when( 'is_email' )->alias( static fn( string $mail ): bool => false !== filter_var( $mail, FILTER_VALIDATE_EMAIL ) );
		Functions\when( 'sanitize_email' )->alias( 'trim' );
		Functions\when( 'sanitize_text_field' )->alias( static fn( string $text ): string => trim( strip_tags( $text ) ) );
		Functions\when( 'sanitize_key' )->alias( static fn( $k ): string => strtolower( (string) preg_replace( '/[^a-z0-9_\-]/i', '', (string) $k ) ) );
		Functions\when( 'shortcode_atts' )->alias( static fn( array $pairs, array $atts ): array => array_merge( $pairs, array_intersect_key( $atts, $pairs ) ) );
		Functions\when( 'wp_enqueue_style' )->justReturn( null );
		Functions\when( 'wp_enqueue_script' )->justReturn( null );
		$stored = &$this->stored;
		Functions\when( 'get_option' )->alias(
			static function ( string $name ) use ( &$stored ) {
				if ( Contact::OPTION === $name ) {
					return $stored;
				}
				return false;
			}
		);
	}

	/**
	 * Brain Monkey beenden.
	 */
	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	/**
	 * Im Quelltext steht der Wert nur rückwärts, Klammern getauscht, Umlaute heil.
	 */
	public function test_encode(): void {
		$this->assertSame( 'ed.elpmaxe@olah', Contact::encode( 'halo@example.de' ) );
		$this->assertSame( '0 (0) 94+', Contact::encode( '+49 (0) 0' ) );
		$this->assertSame( 'rellüM', Contact::reverse( 'Müller' ) );
	}

	/**
	 * Geschützte Ausgabe enthält die Adresse nie im Klartext; ungültige Adressen erscheinen nicht.
	 */
	public function test_render_hides_plain_value(): void {
		$html = Contact::render( 'email', 'kontakt@example.de' );
		$this->assertStringNotContainsString( 'kontakt@example.de', $html );
		$this->assertStringContainsString( 'ed.elpmaxe@tkatnok', $html );
		$this->assertStringContainsString( 'data-bid-typ="email"', $html );
		$this->assertStringContainsString( 'direction:rtl', $html );
		$this->assertSame( '', Contact::render( 'email', 'kaputt' ) );
		$this->assertSame( '', Contact::render( 'strasse', 'Weg 1' ) );
		$this->assertSame( '', Contact::render( 'telefon', '  ' ) );
	}

	/**
	 * Pflichtfelder: Name, Straße, Ort, E-Mail.
	 */
	public function test_missing(): void {
		$this->assertSame( array( 'name', 'strasse', 'ort', 'email' ), Contact::missing( array() ) );
		$this->assertSame(
			array( 'email' ),
			Contact::missing(
				array(
					'name'    => 'A',
					'strasse' => 'B 1',
					'ort'     => '12345 C',
					'email'   => ' ',
				)
			)
		);
	}

	/**
	 * Kurzcode: Beschriftung nur mit Wert, Anschrift zeilenweise oder in einer Zeile, MStV mit Rückfall.
	 */
	public function test_shortcode(): void {
		$this->stored = array(
			'name'    => 'Alex Beispiel',
			'strasse' => 'Musterweg 1',
			'ort'     => '12345 Musterstadt',
			'email'   => 'hallo@example.de',
		);
		$this->assertSame( '', Contact::shortcode( array( 'feld' => 'telefon', 'vor' => 'Telefon: ' ) ) );
		$this->assertSame( '', Contact::shortcode( array( 'feld' => 'ustid' ) ) );
		$this->assertSame( 'Musterweg 1<br />12345 Musterstadt', Contact::shortcode( array( 'feld' => 'anschrift' ) ) );
		$this->assertSame(
			'Musterweg 1, 12345 Musterstadt',
			Contact::shortcode(
				array(
					'feld' => 'anschrift',
					'form' => 'zeile',
				)
			)
		);
		$email = Contact::shortcode( array( 'feld' => 'email' ) );
		$this->assertStringNotContainsString( 'hallo@example.de', $email );
		$mstv = Contact::shortcode( array( 'feld' => 'mstv' ) );
		$this->assertStringContainsString( 'leipsieB xelA', $mstv );
		$this->assertStringEndsWith( ', Anschrift wie oben', $mstv );
		$this->assertSame( '', Contact::shortcode( array( 'feld' => 'unbekannt' ) ) );

		$this->stored['telefon'] = '+49 30 123';
		$this->stored['ustid']   = 'DE123456789';
		$this->assertStringStartsWith( 'Telefon: <span', Contact::shortcode( array( 'feld' => 'telefon', 'vor' => 'Telefon: ' ) ) );
		$this->assertStringContainsString( 'DE123456789', Contact::shortcode( array( 'feld' => 'ustid' ) ) );
	}

	/**
	 * Bereinigung: ungültige E-Mail wird verworfen, Telefon und USt-ID nur mit erlaubten Zeichen.
	 */
	public function test_sanitize(): void {
		$clean = Contact::sanitize(
			array(
				'name'    => ' <b>Alex</b> ',
				'email'   => 'keine-adresse',
				'telefon' => '+49 (0)30 / 123-45 <script>',
				'ustid'   => 'de 123.456.789',
				'fremd'   => 'x',
			)
		);
		$this->assertSame( 'Alex', $clean['name'] );
		$this->assertSame( '', $clean['email'] );
		$this->assertSame( '+49 (0)30 / 123-45', $clean['telefon'] );
		$this->assertSame( 'DE123456789', $clean['ustid'] );
		$this->assertArrayNotHasKey( 'fremd', $clean );
		$this->assertSame( array(), array_diff_key( Contact::sanitize( 'kaputt' ), array_flip( array_merge( Contact::FIELDS, Contact::PLAIN_FIELDS ) ) ) );
	}

	/**
	 * Adressen im Seitentext und `mailto:`-Links werden geschützt, Formularwerte und Code nicht.
	 */
	public function test_protect_emails(): void {
		$html = '<p>Schreib an info@example.de oder <a href="mailto:hallo@example.de?subject=Hi">hier</a>.</p>'
			. '<input value="form@example.de"><code>code@example.de</code><p>kein@adresse</p>';
		$out  = Contact::protect_content( $html );
		$this->assertStringNotContainsString( 'info@example.de', $out );
		$this->assertStringNotContainsString( 'mailto:', $out );
		$this->assertStringNotContainsString( 'hallo@example.de', $out );
		$this->assertStringContainsString( 'value="form@example.de"', $out );
		$this->assertStringContainsString( '<code>code@example.de</code>', $out );
		$this->assertStringContainsString( 'kein@adresse', $out );
		$this->assertSame( '<p>ohne</p>', Contact::protect_content( '<p>ohne</p>' ) );
	}

	/**
	 * Kurzcode in Seiten erkennen.
	 */
	public function test_page_uses_shortcode(): void {
		$this->assertTrue( Contact::page_uses_shortcode( 'E-Mail: [bid_kontakt feld="email"]' ) );
		$this->assertTrue( Contact::page_uses_shortcode( '[bid_kontakt]' ) );
		$this->assertFalse( Contact::page_uses_shortcode( '[bid_kontaktformular]' ) );
	}

	/**
	 * Kontaktformular schickt an die Impressum-Adresse, wenn sie gespeichert ist.
	 */
	public function test_contact_form_uses_imprint_email(): void {
		Functions\when( 'apply_filters' )->returnArg( 2 );
		$this->stored = array( 'email' => 'impressum@example.de' );
		$this->assertSame( 'impressum@example.de', ContactForm::inbox() );
	}

	/**
	 * Die Seitenvorlagen nutzen den Kurzcode statt Platzhaltern für die Anbieterangaben.
	 */
	public function test_page_templates_use_shortcode(): void {
		$data = json_decode( (string) file_get_contents( dirname( __DIR__, 2 ) . '/data/pages.json' ), true );
		$this->assertIsArray( $data );
		$pages = array_column( $data['pages'], 'content', 'slug' );
		foreach ( array( 'impressum', 'datenschutz' ) as $slug ) {
			$this->assertTrue( Contact::page_uses_shortcode( $pages[ $slug ] ), $slug );
			$this->assertDoesNotMatchRegularExpression( '/[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,}/', $pages[ $slug ], $slug );
		}
		$this->assertStringContainsString( '[bid_kontakt feld="mstv"]', $pages['impressum'] );
		$this->assertStringNotContainsString( 'Angaben nach § 5 DDG ergänzt der Inhaber', $pages['impressum'] );
	}

	/**
	 * Knopf „Angaben einsetzen“: alte Platzhalter werden ersetzt, eigener Text bleibt, nichts doppelt.
	 */
	public function test_insert_into(): void {
		$data  = json_decode( (string) file_get_contents( dirname( __DIR__, 2 ) . '/data/pages.json' ), true );
		$pages = array_column( $data['pages'], 'content', 'slug' );

		$old_imprint = Contact::OLD_PLACEHOLDERS['impressum']['anbieter'] . "\n\n<!-- wp:paragraph -->\n<p>Eigener Text.</p>\n<!-- /wp:paragraph -->\n\n" . Contact::OLD_PLACEHOLDERS['impressum']['mstv'];
		$new         = Contact::insert_into( 'impressum', $old_imprint );
		$this->assertStringNotContainsString( 'PLATZHALTER', $new );
		$this->assertStringContainsString( 'Eigener Text.', $new );
		$this->assertStringContainsString( '[bid_kontakt feld="email"]', $new );
		$this->assertStringContainsString( '[bid_kontakt feld="mstv"]', $new );
		$this->assertStringContainsString( Contact::imprint_block(), $pages['impressum'] );

		$free = Contact::insert_into( 'impressum', '<p>Hallo</p>' );
		$this->assertStringStartsWith( '<!-- wp:heading -->', $free );
		$this->assertStringContainsString( '<p>Hallo</p>', $free );
		$this->assertSame( $free, Contact::insert_into( 'impressum', $free ) );

		$privacy = Contact::insert_into( 'datenschutz', '<!-- wp:paragraph -->' . "\n" . Contact::OLD_PLACEHOLDERS['datenschutz']['anbieter'] . "\n" . '<!-- /wp:paragraph -->' );
		$this->assertStringContainsString( '[bid_kontakt feld="anschrift" form="zeile"]', $privacy );
		$this->assertStringNotContainsString( 'PLATZHALTER', $privacy );

		$heading = Contact::insert_into( 'datenschutz', "<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">1. Verantwortlich</h2>\n<!-- /wp:heading -->\n\n<p>Rest</p>" );
		$this->assertMatchesRegularExpression( '#Verantwortlich</h2>\n<!-- /wp:heading -->\n\n<!-- wp:paragraph -->\n<p>\[bid_kontakt feld="name"\]#', $heading );
		$this->assertStringEndsWith( '<p>Rest</p>', $heading );
	}

	/**
	 * Name und Telefonnummer aus der Maske stehen im Seitentext nie im Klartext, Attribute und Code bleiben.
	 */
	public function test_protect_values(): void {
		$this->stored = array(
			'name'    => 'Erika Mustermann',
			'telefon' => '+49 170 1234567',
		);

		$html = '<p>Betreiberin: Erika Mustermann<br>Telefon: +49 170 1234567</p><input value="Erika Mustermann"><code>Erika Mustermann</code>';
		$out  = Contact::protect_content( $html );
		$this->assertStringNotContainsString( '<p>Betreiberin: Erika Mustermann', $out );
		$this->assertStringNotContainsString( '+49 170 1234567</p>', $out );
		$this->assertStringContainsString( Contact::encode( 'Erika Mustermann' ), $out );
		$this->assertStringContainsString( 'value="Erika Mustermann"', $out );
		$this->assertStringContainsString( '<code>Erika Mustermann</code>', $out );
		$this->assertSame( '<p>ohne</p>', Contact::protect_content( '<p>ohne</p>' ) );
	}

	/**
	 * Knopf „Angaben einsetzen“: Klartext wird Kurzcode, alte Datenschutz-Platzhalter bekommen die Angaben des Inhabers.
	 */
	public function test_insert_into_replaces_plain_values_and_facts(): void {
		$this->stored = array(
			'name'  => 'Erika Mustermann',
			'email' => 'erika@example.de',
		);

		$imprint = Contact::insert_into( 'impressum', '<p>Erika Mustermann<br>erika@example.de</p>' );
		$this->assertStringNotContainsString( 'Mustermann', $imprint );
		$this->assertStringNotContainsString( 'erika@example.de', $imprint );
		$this->assertStringContainsString( '[bid_kontakt feld="name"]', $imprint );

		$old     = '<p>Verantwortlich: [bid_kontakt feld="name"]</p><p>Die Website liegt bei Hostinger [PLATZHALTER: Firmenname und Anschrift laut Vertrag]. Mit dem Anbieter besteht ein Vertrag zur Auftragsverarbeitung nach Art. 28 DSGVO [PLATZHALTER: Abschluss bestätigen].</p><p>Stand: [PLATZHALTER: Datum der Veröffentlichung]</p>';
		$privacy = Contact::insert_into( 'datenschutz', $old );
		$this->assertStringNotContainsString( 'PLATZHALTER', $privacy );
		$this->assertStringContainsString( Contact::PRIVACY_HOSTING, $privacy );
		$this->assertStringContainsString( 'Stand: Dezember 2026', $privacy );
	}

	/**
	 * Emoji und oEmbed: der alte Satz in Abschnitt 8 wird getauscht, mehrfaches Anwenden ändert nichts mehr.
	 */
	public function test_update_privacy_text(): void {
		$old = '<ul><!-- wp:list-item --><li>Keine Kommentarfunktion und keine Profilbilder (kein Gravatar). Sollte ein Beitrag einmal ein Video einbetten.</li></ul>';
		$new = Contact::update_privacy_text( $old );
		$this->assertStringContainsString( 'oEmbed', $new );
		$this->assertStringContainsString( 'Emoji', $new );
		$this->assertStringContainsString( 'Sollte ein Beitrag einmal ein Video einbetten.', $new );
		$this->assertSame( $new, Contact::update_privacy_text( $new ) );
		$this->assertSame( '<p>eigener Text</p>', Contact::update_privacy_text( '<p>eigener Text</p>' ) );
	}

	/**
	 * Die Vorlage in pages.json enthält schon den neuen Wortlaut.
	 */
	public function test_page_template_has_new_privacy_text(): void {
		$json = (string) file_get_contents( dirname( __DIR__, 2 ) . '/data/pages.json' );
		foreach ( Contact::PRIVACY_EXTRAS as $old => $new ) {
			$this->assertStringNotContainsString( $old, $json );
			$this->assertStringContainsString( $new, $json );
		}
	}
}
