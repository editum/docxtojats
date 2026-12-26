<?php

namespace docx2jats\objectModel;

/**
 * Decodes legacy OOXML symbol elements (<w:sym w:font="..." w:char="..."/>)
 * and symbol-encoded text runs (Symbol, Wingdings, Webdings, MT Extra, and
 * Windows Symbol PUA codepoints U+F020..U+F0FF) into standard Unicode UTF-8.
 */
class SymbolFontMapper
{
	/**
	 * Adobe/Microsoft Symbol font (0x20..0xFE -> Unicode codepoint).
	 * Based on the official Unicode Consortium Symbol encoding table (symbol.txt).
	 */
	private const SYMBOL_MAP = [
		0x20 => 0x0020, // SPACE
		0x21 => 0x0021, // EXCLAMATION MARK
		0x22 => 0x2200, // FOR ALL
		0x23 => 0x0023, // NUMBER SIGN
		0x24 => 0x2203, // THERE EXISTS
		0x25 => 0x0025, // PERCENT SIGN
		0x26 => 0x0026, // AMPERSAND
		0x27 => 0x220B, // CONTAINS AS MEMBER
		0x28 => 0x0028, // LEFT PARENTHESIS
		0x29 => 0x0029, // RIGHT PARENTHESIS
		0x2A => 0x2217, // ASTERISK OPERATOR
		0x2B => 0x002B, // PLUS SIGN
		0x2C => 0x002C, // COMMA
		0x2D => 0x2212, // MINUS SIGN
		0x2E => 0x002E, // FULL STOP
		0x2F => 0x002F, // SOLIDUS
		0x30 => 0x0030, // DIGIT ZERO
		0x31 => 0x0031, // DIGIT ONE
		0x32 => 0x0032, // DIGIT TWO
		0x33 => 0x0033, // DIGIT THREE
		0x34 => 0x0034, // DIGIT FOUR
		0x35 => 0x0035, // DIGIT FIVE
		0x36 => 0x0036, // DIGIT SIX
		0x37 => 0x0037, // DIGIT SEVEN
		0x38 => 0x0038, // DIGIT EIGHT
		0x39 => 0x0039, // DIGIT NINE
		0x3A => 0x003A, // COLON
		0x3B => 0x003B, // SEMICOLON
		0x3C => 0x003C, // LESS-THAN SIGN
		0x3D => 0x003D, // EQUALS SIGN
		0x3E => 0x003E, // GREATER-THAN SIGN
		0x3F => 0x003F, // QUESTION MARK
		0x40 => 0x2245, // APPROXIMATELY EQUAL TO
		0x41 => 0x0391, // GREEK CAPITAL LETTER ALPHA
		0x42 => 0x0392, // GREEK CAPITAL LETTER BETA
		0x43 => 0x03A7, // GREEK CAPITAL LETTER CHI
		0x44 => 0x0394, // GREEK CAPITAL LETTER DELTA
		0x45 => 0x0395, // GREEK CAPITAL LETTER EPSILON
		0x46 => 0x03A6, // GREEK CAPITAL LETTER PHI
		0x47 => 0x0393, // GREEK CAPITAL LETTER GAMMA
		0x48 => 0x0397, // GREEK CAPITAL LETTER ETA
		0x49 => 0x0399, // GREEK CAPITAL LETTER IOTA
		0x4A => 0x03D1, // GREEK THETA SYMBOL
		0x4B => 0x039A, // GREEK CAPITAL LETTER KAPPA
		0x4C => 0x039B, // GREEK CAPITAL LETTER LAMDA
		0x4D => 0x039C, // GREEK CAPITAL LETTER MU
		0x4E => 0x039D, // GREEK CAPITAL LETTER NU
		0x4F => 0x039F, // GREEK CAPITAL LETTER OMICRON
		0x50 => 0x03A0, // GREEK CAPITAL LETTER PI
		0x51 => 0x0398, // GREEK CAPITAL LETTER THETA
		0x52 => 0x03A1, // GREEK CAPITAL LETTER RHO
		0x53 => 0x03A3, // GREEK CAPITAL LETTER SIGMA
		0x54 => 0x03A4, // GREEK CAPITAL LETTER TAU
		0x55 => 0x03A5, // GREEK CAPITAL LETTER UPSILON
		0x56 => 0x03C2, // GREEK SMALL LETTER FINAL SIGMA
		0x57 => 0x03A9, // GREEK CAPITAL LETTER OMEGA
		0x58 => 0x039E, // GREEK CAPITAL LETTER XI
		0x59 => 0x03A8, // GREEK CAPITAL LETTER PSI
		0x5A => 0x0396, // GREEK CAPITAL LETTER ZETA
		0x5B => 0x005B, // LEFT SQUARE BRACKET
		0x5C => 0x2234, // THEREFORE
		0x5D => 0x005D, // RIGHT SQUARE BRACKET
		0x5E => 0x22A5, // UP TACK
		0x5F => 0x005F, // LOW LINE
		0x60 => 0xF8E5, // RADICAL EXTENDER (fallback below if needed)
		0x61 => 0x03B1, // GREEK SMALL LETTER ALPHA
		0x62 => 0x03B2, // GREEK SMALL LETTER BETA
		0x63 => 0x03C7, // GREEK SMALL LETTER CHI
		0x64 => 0x03B4, // GREEK SMALL LETTER DELTA
		0x65 => 0x03B5, // GREEK SMALL LETTER EPSILON
		0x66 => 0x03C6, // GREEK SMALL LETTER PHI
		0x67 => 0x03B3, // GREEK SMALL LETTER GAMMA
		0x68 => 0x03B7, // GREEK SMALL LETTER ETA
		0x69 => 0x03B9, // GREEK SMALL LETTER IOTA
		0x6A => 0x03D5, // GREEK PHI SYMBOL
		0x6B => 0x03BA, // GREEK SMALL LETTER KAPPA
		0x6C => 0x03BB, // GREEK SMALL LETTER LAMDA
		0x6D => 0x03BC, // GREEK SMALL LETTER MU
		0x6E => 0x03BD, // GREEK SMALL LETTER NU
		0x6F => 0x03BF, // GREEK SMALL LETTER OMICRON
		0x70 => 0x03C0, // GREEK SMALL LETTER PI
		0x71 => 0x03B8, // GREEK SMALL LETTER THETA
		0x72 => 0x03C1, // GREEK SMALL LETTER RHO
		0x73 => 0x03C3, // GREEK SMALL LETTER SIGMA
		0x74 => 0x03C4, // GREEK SMALL LETTER TAU
		0x75 => 0x03C5, // GREEK SMALL LETTER UPSILON
		0x76 => 0x03D6, // GREEK PI SYMBOL
		0x77 => 0x03C9, // GREEK SMALL LETTER OMEGA
		0x78 => 0x03BE, // GREEK SMALL LETTER XI
		0x79 => 0x03C8, // GREEK SMALL LETTER PSI
		0x7A => 0x03B6, // GREEK SMALL LETTER ZETA
		0x7B => 0x007B, // LEFT CURLY BRACKET
		0x7C => 0x007C, // VERTICAL LINE
		0x7D => 0x007D, // RIGHT CURLY BRACKET
		0x7E => 0x223C, // TILDE OPERATOR
		0xA0 => 0x20AC, // EURO SIGN
		0xA1 => 0x03D2, // GREEK UPSILON WITH HOOK SYMBOL
		0xA2 => 0x2032, // PRIME
		0xA3 => 0x2264, // LESS-THAN OR EQUAL TO
		0xA4 => 0x2044, // FRACTION SLASH
		0xA5 => 0x221E, // INFINITY
		0xA6 => 0x0192, // LATIN SMALL LETTER F WITH HOOK
		0xA7 => 0x2663, // BLACK CLUB SUIT
		0xA8 => 0x2666, // BLACK DIAMOND SUIT
		0xA9 => 0x2665, // BLACK HEART SUIT
		0xAA => 0x2660, // BLACK SPADE SUIT
		0xAB => 0x2194, // LEFT RIGHT ARROW
		0xAC => 0x2190, // LEFTWARDS ARROW
		0xAD => 0x2191, // UPWARDS ARROW
		0xAE => 0x2192, // RIGHTWARDS ARROW
		0xAF => 0x2193, // DOWNWARDS ARROW
		0xB0 => 0x00B0, // DEGREE SIGN
		0xB1 => 0x00B1, // PLUS-MINUS SIGN
		0xB2 => 0x2033, // DOUBLE PRIME
		0xB3 => 0x2265, // GREATER-THAN OR EQUAL TO
		0xB4 => 0x00D7, // MULTIPLICATION SIGN
		0xB5 => 0x221D, // PROPORTIONAL TO
		0xB6 => 0x2202, // PARTIAL DIFFERENTIAL
		0xB7 => 0x2022, // BULLET
		0xB8 => 0x00F7, // DIVISION SIGN
		0xB9 => 0x2260, // NOT EQUAL TO
		0xBA => 0x2261, // IDENTICAL TO
		0xBB => 0x2248, // ALMOST EQUAL TO
		0xBC => 0x2026, // HORIZONTAL ELLIPSIS
		0xBD => 0x23D0, // VERTICAL LINE EXTENSION
		0xBE => 0x23AF, // HORIZONTAL LINE EXTENSION
		0xBF => 0x21B5, // DOWNWARDS ARROW WITH CORNER LEFTWARDS
		0xC0 => 0x2135, // ALEF SYMBOL
		0xC1 => 0x2111, // BLACK-LETTER CAPITAL I
		0xC2 => 0x211C, // BLACK-LETTER CAPITAL R
		0xC3 => 0x2118, // SCRIPT CAPITAL P
		0xC4 => 0x2297, // CIRCLED TIMES
		0xC5 => 0x2295, // CIRCLED PLUS
		0xC6 => 0x2205, // EMPTY SET
		0xC7 => 0x2229, // INTERSECTION
		0xC8 => 0x222A, // UNION
		0xC9 => 0x2283, // SUPERSET OF
		0xCA => 0x2287, // SUPERSET OF OR EQUAL TO
		0xCB => 0x2284, // NOT A SUBSET OF
		0xCC => 0x2282, // SUBSET OF
		0xCD => 0x2286, // SUBSET OF OR EQUAL TO
		0xCE => 0x2208, // ELEMENT OF
		0xCF => 0x2209, // NOT AN ELEMENT OF
		0xD0 => 0x2220, // ANGLE
		0xD1 => 0x2207, // NABLA
		0xD2 => 0x00AE, // REGISTERED SIGN
		0xD3 => 0x00A9, // COPYRIGHT SIGN
		0xD4 => 0x2122, // TRADE MARK SIGN
		0xD5 => 0x220F, // N-ARY PRODUCT
		0xD6 => 0x221A, // SQUARE ROOT
		0xD7 => 0x22C5, // DOT OPERATOR
		0xD8 => 0x00AC, // NOT SIGN
		0xD9 => 0x2227, // LOGICAL AND
		0xDA => 0x2228, // LOGICAL OR
		0xDB => 0x21D4, // LEFT RIGHT DOUBLE ARROW
		0xDC => 0x21D0, // LEFTWARDS DOUBLE ARROW
		0xDD => 0x21D1, // UPWARDS DOUBLE ARROW
		0xDE => 0x21D2, // RIGHTWARDS DOUBLE ARROW
		0xDF => 0x21D3, // DOWNWARDS DOUBLE ARROW
		0xE0 => 0x25CA, // LOZENGE
		0xE1 => 0x27E8, // MATHEMATICAL LEFT ANGLE BRACKET
		0xE2 => 0x00AE, // REGISTERED SIGN (sans)
		0xE3 => 0x00A9, // COPYRIGHT SIGN (sans)
		0xE4 => 0x2122, // TRADE MARK SIGN (sans)
		0xE5 => 0x2211, // N-ARY SUMMATION
		0xE6 => 0x239B, // LEFT PARENTHESIS UPPER HOOK
		0xE7 => 0x239C, // LEFT PARENTHESIS EXTENSION
		0xE8 => 0x239D, // LEFT PARENTHESIS LOWER HOOK
		0xE9 => 0x23A1, // LEFT SQUARE BRACKET UPPER CORNER
		0xEA => 0x23A2, // LEFT SQUARE BRACKET EXTENSION
		0xEB => 0x23A3, // LEFT SQUARE BRACKET LOWER CORNER
		0xEC => 0x23A7, // LEFT CURLY BRACKET UPPER HOOK
		0xED => 0x23A8, // LEFT CURLY BRACKET MIDDLE PIECE
		0xEE => 0x23A9, // LEFT CURLY BRACKET LOWER HOOK
		0xEF => 0x23AA, // CURLY BRACKET EXTENSION
		0xF1 => 0x27E9, // MATHEMATICAL RIGHT ANGLE BRACKET
		0xF2 => 0x222B, // INTEGRAL
		0xF3 => 0x2320, // TOP HALF INTEGRAL
		0xF4 => 0x23AE, // INTEGRAL EXTENSION
		0xF5 => 0x2321, // BOTTOM HALF INTEGRAL
		0xF6 => 0x239E, // RIGHT PARENTHESIS UPPER HOOK
		0xF7 => 0x239F, // RIGHT PARENTHESIS EXTENSION
		0xF8 => 0x23A0, // RIGHT PARENTHESIS LOWER HOOK
		0xF9 => 0x23A4, // RIGHT SQUARE BRACKET UPPER CORNER
		0xFA => 0x23A5, // RIGHT SQUARE BRACKET EXTENSION
		0xFB => 0x23A6, // RIGHT SQUARE BRACKET LOWER CORNER
		0xFC => 0x23AB, // RIGHT CURLY BRACKET UPPER HOOK
		0xFD => 0x23AC, // RIGHT CURLY BRACKET MIDDLE PIECE
		0xFE => 0x23AD, // RIGHT CURLY BRACKET LOWER HOOK
	];

	/**
	 * Common Wingdings glyphs mapped to standard Unicode.
	 */
	private const WINGDINGS_MAP = [
		0x20 => 0x0020,
		0x46 => 0x261E, // WHITE RIGHT POINTING INDEX
		0x4A => 0x263A, // WHITE SMILING FACE
		0x4C => 0x2639, // WHITE FROWNING FACE
		0x6C => 0x25CF, // BLACK CIRCLE
		0x6D => 0x274D, // SHADOWED WHITE CIRCLE
		0x6E => 0x25A0, // BLACK SQUARE
		0x6F => 0x25A1, // WHITE SQUARE
		0x70 => 0x25A1, // WHITE SQUARE
		0x71 => 0x2751, // LOWER RIGHT SHADOWED WHITE SQUARE
		0x72 => 0x2752, // UPPER RIGHT SHADOWED WHITE SQUARE
		0x73 => 0x25C6, // BLACK DIAMOND
		0x74 => 0x25C6, // BLACK DIAMOND
		0x75 => 0x25C6, // BLACK DIAMOND
		0x76 => 0x2756, // BLACK DIAMOND MINUS WHITE X
		0x77 => 0x25C6, // BLACK DIAMOND
		0x78 => 0x2327, // X IN A RECTANGLE BOX
		0x79 => 0x2353, // APL FUNCTIONAL SYMBOL QUAD UP CARET
		0x80 => 0x24EA, // CIRCLED DIGIT ZERO
		0x81 => 0x2460, // CIRCLED DIGIT ONE
		0x82 => 0x2461, // CIRCLED DIGIT TWO
		0x83 => 0x2462, // CIRCLED DIGIT THREE
		0x84 => 0x2463, // CIRCLED DIGIT FOUR
		0x85 => 0x2464, // CIRCLED DIGIT FIVE
		0x86 => 0x2465, // CIRCLED DIGIT SIX
		0x87 => 0x2466, // CIRCLED DIGIT SEVEN
		0x88 => 0x2467, // CIRCLED DIGIT EIGHT
		0x89 => 0x2468, // CIRCLED DIGIT NINE
		0x8A => 0x2469, // CIRCLED NUMBER TEN
		0x9F => 0x2022, // BULLET
		0xA1 => 0x25CB, // WHITE CIRCLE
		0xA2 => 0x25CB, // WHITE CIRCLE
		0xA7 => 0x25AA, // BLACK SMALL SQUARE
		0xA8 => 0x25FB, // WHITE MEDIUM SQUARE
		0xAB => 0x2605, // BLACK STAR
		0xAC => 0x2736, // SIX POINTED BLACK STAR
		0xB5 => 0x272A, // CIRCLED WHITE STAR
		0xD8 => 0x27A2, // THREE-D TOP-LIGHTED RIGHTWARDS ARROWHEAD
		0xDF => 0x2190, // LEFTWARDS ARROW
		0xE0 => 0x2192, // RIGHTWARDS ARROW
		0xE1 => 0x2191, // UPWARDS ARROW
		0xE2 => 0x2193, // DOWNWARDS ARROW
		0xE3 => 0x2196, // NORTH WEST ARROW
		0xE4 => 0x2197, // NORTH EAST ARROW
		0xE5 => 0x2199, // SOUTH WEST ARROW
		0xE6 => 0x2198, // SOUTH EAST ARROW
		0xE7 => 0x2190, // LEFTWARDS ARROW
		0xE8 => 0x2192, // RIGHTWARDS ARROW
		0xE9 => 0x2191, // UPWARDS ARROW
		0xEA => 0x2193, // DOWNWARDS ARROW
		0xEF => 0x21E6, // LEFTWARDS WHITE ARROW
		0xF0 => 0x21E8, // RIGHTWARDS WHITE ARROW
		0xF1 => 0x21E7, // UPWARDS WHITE ARROW
		0xF2 => 0x21E9, // DOWNWARDS WHITE ARROW
		0xF3 => 0x2194, // LEFT RIGHT ARROW
		0xF4 => 0x2195, // UP DOWN ARROW
		0xFB => 0x2717, // BALLOT X
		0xFC => 0x2713, // CHECK MARK
		0xFD => 0x2612, // BALLOT BOX WITH X
		0xFE => 0x2611, // BALLOT BOX WITH CHECK
	];

	/**
	 * Common Wingdings 2 glyphs mapped to standard Unicode.
	 */
	private const WINGDINGS2_MAP = [
		0x20 => 0x0020,
		0x4F => 0x2717, // BALLOT X
		0x50 => 0x2713, // CHECK MARK
		0x51 => 0x2612, // BALLOT BOX WITH X
		0x52 => 0x2611, // BALLOT BOX WITH CHECK
		0x53 => 0x2612, // BALLOT BOX WITH X
		0x54 => 0x2611, // BALLOT BOX WITH CHECK
		0x97 => 0x25CF, // BLACK CIRCLE
		0x98 => 0x25CB, // WHITE CIRCLE
		0xA2 => 0x25A0, // BLACK SQUARE
		0xA3 => 0x25A1, // WHITE SQUARE
	];

	/**
	 * Common Wingdings 3 arrows mapped to standard Unicode.
	 */
	private const WINGDINGS3_MAP = [
		0x20 => 0x0020,
		0x60 => 0x2190, // LEFTWARDS ARROW
		0x61 => 0x2192, // RIGHTWARDS ARROW
		0x62 => 0x2191, // UPWARDS ARROW
		0x63 => 0x2193, // DOWNWARDS ARROW
		0x64 => 0x2196, // NORTH WEST ARROW
		0x65 => 0x2197, // NORTH EAST ARROW
		0x66 => 0x2199, // SOUTH WEST ARROW
		0x67 => 0x2198, // SOUTH EAST ARROW
		0x68 => 0x2194, // LEFT RIGHT ARROW
		0x69 => 0x2195, // UP DOWN ARROW
		0x70 => 0x25B2, // BLACK UP-POINTING TRIANGLE
		0x71 => 0x25BC, // BLACK DOWN-POINTING TRIANGLE
		0x72 => 0x25B3, // WHITE UP-POINTING TRIANGLE
		0x73 => 0x25BD, // WHITE DOWN-POINTING TRIANGLE
		0x74 => 0x25C0, // BLACK LEFT-POINTING TRIANGLE
		0x75 => 0x25B6, // BLACK RIGHT-POINTING TRIANGLE
	];

	/**
	 * Common MathType MT Extra glyphs mapped to standard Unicode.
	 */
	private const MT_EXTRA_MAP = [
		0x20 => 0x0020,
		0x22 => 0x2032, // PRIME
		0x23 => 0x2033, // DOUBLE PRIME
		0x24 => 0x2034, // TRIPLE PRIME
		0x31 => 0x2210, // N-ARY COPRODUCT
		0x36 => 0x22B4, // NORMAL SUBGROUP OF OR EQUAL TO
		0x37 => 0x22B5, // CONTAINS AS NORMAL SUBGROUP OR EQUAL TO
		0x3C => 0x227A, // PRECEDES
		0x3E => 0x227B, // SUCCEEDS
		0x43 => 0x2218, // RING OPERATOR
		0x44 => 0x2206, // INCREMENT
		0x49 => 0x2229, // INTERSECTION
		0x4B => 0x2026, // HORIZONTAL ELLIPSIS
		0x4C => 0x22EF, // MIDLINE HORIZONTAL ELLIPSIS
		0x4D => 0x22EE, // VERTICAL ELLIPSIS
		0x4E => 0x22F0, // UP RIGHT DIAGONAL ELLIPSIS
		0x4F => 0x22F1, // DOWN RIGHT DIAGONAL ELLIPSIS
		0x62 => 0x2190, // LEFTWARDS ARROW
		0x63 => 0x2192, // RIGHTWARDS ARROW
		0x64 => 0x2194, // LEFT RIGHT ARROW
		0x68 => 0x210F, // PLANCK CONSTANT OVER TWO PI
		0x6C => 0x2113, // SCRIPT SMALL L
		0x70 => 0x2220, // ANGLE
		0x71 => 0x2221, // MEASURED ANGLE
		0x72 => 0x2222, // SPHERICAL ANGLE
		0x73 => 0x2236, // RATIO
		0x74 => 0x2237, // PROPORTION
	];

	/**
	 * Check whether the given font name refers to a legacy non-Unicode symbol font.
	 */
	public static function isLegacySymbolFont(?string $fontName): bool
	{
		return self::getFontMap($fontName) !== null;
	}

	/**
	 * Decode a <w:sym w:font="..." w:char="..."/> element to standard Unicode UTF-8.
	 * Returns empty string if the character cannot be decoded safely.
	 */
	public static function decodeSym(?string $fontName, ?string $hexChar): string
	{
		if ($hexChar === null) {
			return '';
		}
		$cleanHex = trim($hexChar);
		if ($cleanHex === '' || !ctype_xdigit($cleanHex)) {
			return '';
		}

		$code = hexdec($cleanHex);
		$map = self::getFontMap($fontName);

		if ($map !== null) {
			$byte = ($code >= 0xF000 && $code <= 0xF0FF) ? ($code - 0xF000) : $code;
			if (isset($map[$byte])) {
				return self::codepointToUtf8($map[$byte]);
			}
			// If the codepoint is already standard Unicode (outside PUA), emit it directly
			if ($code >= 0x20 && ($code < 0xE000 || $code > 0xF8FF)) {
				return self::codepointToUtf8($code);
			}
			return '';
		}

		// Non-legacy / unknown font:
		// If codepoint falls in Windows Symbol PUA block (U+F020..U+F0FF), try Symbol map fallback
		if ($code >= 0xF020 && $code <= 0xF0FF) {
			$byte = $code - 0xF000;
			if (isset(self::SYMBOL_MAP[$byte])) {
				return self::codepointToUtf8(self::SYMBOL_MAP[$byte]);
			}
			return '';
		}

		// Standard Unicode font (e.g., Times New Roman, Cambria, Arial, Segoe UI Symbol)
		if ($code >= 0x20 && ($code < 0xD800 || $code > 0xDFFF)) {
			return self::codepointToUtf8($code);
		}

		return '';
	}

	/**
	 * Decode text inside a <w:t> element, translating either:
	 * - legacy symbol font runs (e.g. w:rFonts="Symbol" with ASCII/PUA bytes), or
	 * - stray Windows Symbol PUA codepoints (U+F020..U+F0FF) left by Word/LibreOffice.
	 */
	public static function decodeText(string $text, ?string $fontName = null): string
	{
		if ($text === '') {
			return '';
		}

		$map = self::getFontMap($fontName);

		// Fast path: regular font with no PUA characters
		if ($map === null && !preg_match('/[\x{F020}-\x{F0FF}]/u', $text)) {
			return $text;
		}

		$chars = preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY);
		if ($chars === false) {
			return $text;
		}

		$result = '';
		foreach ($chars as $ch) {
			$cp = self::utf8ToCodepoint($ch);
			if ($map !== null) {
				$byte = ($cp >= 0xF000 && $cp <= 0xF0FF) ? ($cp - 0xF000) : $cp;
				if (isset($map[$byte])) {
					$result .= self::codepointToUtf8($map[$byte]);
					continue;
				}
			} elseif ($cp >= 0xF020 && $cp <= 0xF0FF) {
				$byte = $cp - 0xF000;
				if (isset(self::SYMBOL_MAP[$byte])) {
					$result .= self::codepointToUtf8(self::SYMBOL_MAP[$byte]);
					continue;
				}
			}
			$result .= $ch;
		}

		return $result;
	}

	/**
	 * Extract the effective font name from a <w:r> element's <w:rPr><w:rFonts .../> node.
	 */
	public static function extractRunFont(\DOMElement $runElement, \DOMXPath $xpath): ?string
	{
		$rFonts = $xpath->query('w:rPr/w:rFonts', $runElement);
		if (!$rFonts || $rFonts->length === 0) {
			return null;
		}
		/** @var \DOMElement $el */
		$el = $rFonts->item(0);
		foreach (['w:ascii', 'w:hAnsi', 'w:cs', 'w:eastAsia'] as $attr) {
			if ($el->hasAttribute($attr)) {
				$val = trim($el->getAttribute($attr));
				if ($val !== '') {
					return $val;
				}
			}
		}
		return null;
	}

	/**
	 * @return array<int, int>|null
	 */
	private static function getFontMap(?string $fontName): ?array
	{
		if ($fontName === null) {
			return null;
		}
		$norm = strtolower(trim($fontName));
		switch ($norm) {
			case 'symbol':
			case 'symbolmt':
			case 'symbolps':
			case 'standard symbols ps':
			case 'standard symbols l':
				return self::SYMBOL_MAP;
			case 'wingdings':
				return self::WINGDINGS_MAP;
			case 'wingdings 2':
				return self::WINGDINGS2_MAP;
			case 'wingdings 3':
				return self::WINGDINGS3_MAP;
			case 'mt extra':
				return self::MT_EXTRA_MAP;
			default:
				return null;
		}
	}

	private static function codepointToUtf8(int $cp): string
	{
		if ($cp < 0 || $cp > 0x10FFFF || ($cp >= 0xD800 && $cp <= 0xDFFF)) {
			return '';
		}
		if (function_exists('mb_chr')) {
			$ch = mb_chr($cp, 'UTF-8');
			if ($ch !== false) {
				return $ch;
			}
		}
		return html_entity_decode('&#' . $cp . ';', ENT_NOQUOTES, 'UTF-8');
	}

	private static function utf8ToCodepoint(string $char): int
	{
		if (function_exists('mb_ord')) {
			$ord = mb_ord($char, 'UTF-8');
			if ($ord !== false) {
				return $ord;
			}
		}
		$unpacked = unpack('N', mb_convert_encoding($char, 'UCS-4BE', 'UTF-8'));
		return $unpacked ? (int) $unpacked[1] : 0;
	}
}
