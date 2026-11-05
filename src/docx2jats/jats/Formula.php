<?php namespace docx2jats\jats;

/**
 * @file src/docx2jats/jats/Formula.php
 *
 * Distributed under the GNU GPL v3.
 *
 * @brief represents JATS XML inline-formula or disp-formula containing MathML (mml:math)
 */

use docx2jats\objectModel\body\Formula as ModelFormula;

class Formula extends Element {
	const MATHML_NS = 'http://www.w3.org/1998/Math/MathML';
	const OMML_NS = 'http://schemas.openxmlformats.org/officeDocument/2006/math';

	/** @var \XSLTProcessor|null|false */
	private static $xsltProcessor = null;

	public function __construct(ModelFormula $dataObject) {
		parent::__construct($dataObject);
	}

	public function setContent(?string $prefix = null): void {
		/** @var ModelFormula $formula */
		$formula = $this->getDataObject();
		if (!$formula->isInline() && $formula->getFormulaId() > 0) {
			$this->setAttribute('id', ($prefix ?? '') . 'e' . $formula->getFormulaId());
		}

		foreach ($formula->getItems() as $item) {
			if (($item['type'] ?? '') === 'math' && isset($item['node']) && $item['node'] instanceof \DOMElement) {
				$mmlNode = self::convertOmmlNode($item['node'], $this->ownerDocument);
				if ($mmlNode !== null) {
					$this->appendChild($mmlNode);
				}
			} elseif (($item['type'] ?? '') === 'text' && isset($item['text']) && $item['text'] !== '') {
				$mmlMath = $this->ownerDocument->createElementNS(self::MATHML_NS, 'mml:math');
				$mmlText = $this->ownerDocument->createElementNS(self::MATHML_NS, 'mml:mtext');
				$mmlText->appendChild($this->ownerDocument->createTextNode($item['text']));
				$mmlMath->appendChild($mmlText);
				$this->appendChild($mmlMath);
			}
		}

		if ($formula->getLabel() !== null && $formula->getLabel() !== '') {
			$labelEl = $this->ownerDocument->createElement('label');
			$labelEl->appendChild($this->ownerDocument->createTextNode($formula->getLabel()));
			$this->appendChild($labelEl);
		}
	}

	/**
	 * Converts an OMML <m:oMath> DOMElement into a <mml:math> DOMElement owned by $targetDoc.
	 * Uses XSLTProcessor with omml2mathml.xsl when ext-xsl is available, with a native PHP DOM fallback.
	 *
	 * @param \DOMElement $ommlNode
	 * @param \DOMDocument $targetDoc
	 * @return \DOMElement|null
	 */
	public static function convertOmmlNode(\DOMElement $ommlNode, \DOMDocument $targetDoc): ?\DOMElement {
		$processor = self::getXsltProcessor();
		if ($processor !== null) {
			$subDom = new \DOMDocument('1.0', 'UTF-8');
			$importedOmml = $subDom->importNode($ommlNode, true);
			$subDom->appendChild($importedOmml);

			$mmlDoc = @$processor->transformToDoc($subDom);
			if ($mmlDoc instanceof \DOMDocument && $mmlDoc->documentElement instanceof \DOMElement) {
				$root = $mmlDoc->documentElement;
				$root->removeAttribute('xmlns:m');
				$root->removeAttribute('xmlns:w');
				$importedMml = $targetDoc->importNode($root, true);
				if ($importedMml instanceof \DOMElement) {
					return $importedMml;
				}
			}
		}

		return self::convertOmmlNodeFallback($ommlNode, $targetDoc);
	}

	/**
	 * Initializes and caches the XSLTProcessor instance if ext-xsl is available.
	 *
	 * @return \XSLTProcessor|null
	 */
	private static function getXsltProcessor(): ?\XSLTProcessor {
		if (self::$xsltProcessor === false) {
			return null;
		}
		if (self::$xsltProcessor instanceof \XSLTProcessor) {
			return self::$xsltProcessor;
		}

		$xslPath = __DIR__ . '/resources/omml2mathml.xsl';
		if (!class_exists('\XSLTProcessor') || !is_file($xslPath)) {
			self::$xsltProcessor = false;
			return null;
		}

		$xslDoc = new \DOMDocument('1.0', 'UTF-8');
		if (!@$xslDoc->load($xslPath)) {
			self::$xsltProcessor = false;
			return null;
		}

		$proc = new \XSLTProcessor();
		if (!@$proc->importStyleSheet($xslDoc)) {
			self::$xsltProcessor = false;
			return null;
		}

		self::$xsltProcessor = $proc;
		return self::$xsltProcessor;
	}

	/**
	 * Pure-PHP DOM fallback converter from OMML (<m:oMath>) to Presentation MathML (<mml:math>)
	 * when ext-xsl is not installed in the PHP runtime.
	 *
	 * @param \DOMElement $ommlNode
	 * @param \DOMDocument $doc
	 * @return \DOMElement
	 */
	public static function convertOmmlNodeFallback(\DOMElement $ommlNode, \DOMDocument $doc): \DOMElement {
		$math = $doc->createElementNS(self::MATHML_NS, 'mml:math');
		self::convertChildren($ommlNode, $math, $doc);
		return $math;
	}

	private static function convertChildren(\DOMNode $srcParent, \DOMElement $dstParent, \DOMDocument $doc, bool $inEqArr = false): void {
		foreach ($srcParent->childNodes as $child) {
			if (!($child instanceof \DOMElement)) {
				continue;
			}
			self::convertElement($child, $dstParent, $doc, $inEqArr);
		}
	}

	private static function convertElement(\DOMElement $el, \DOMElement $dstParent, \DOMDocument $doc, bool $inEqArr = false): void {
		$local = $el->localName;
		switch ($local) {
			case 'oMathPara':
			case 'oMath':
			case 'e':
			case 'num':
			case 'den':
			case 'sub':
			case 'sup':
			case 'lim':
			case 'deg':
			case 'fName':
			case 'box':
				self::convertChildren($el, $dstParent, $doc, $inEqArr);
				break;

			case 'sSub':
				$msub = $doc->createElementNS(self::MATHML_NS, 'mml:msub');
				$msub->appendChild(self::wrapChildPart($el, 'e', $doc));
				$msub->appendChild(self::wrapChildPart($el, 'sub', $doc));
				$dstParent->appendChild($msub);
				break;

			case 'sSup':
				$msup = $doc->createElementNS(self::MATHML_NS, 'mml:msup');
				$msup->appendChild(self::wrapChildPart($el, 'e', $doc));
				$msup->appendChild(self::wrapChildPart($el, 'sup', $doc));
				$dstParent->appendChild($msup);
				break;

			case 'sSubSup':
				$msubsup = $doc->createElementNS(self::MATHML_NS, 'mml:msubsup');
				$msubsup->appendChild(self::wrapChildPart($el, 'e', $doc));
				$msubsup->appendChild(self::wrapChildPart($el, 'sub', $doc));
				$msubsup->appendChild(self::wrapChildPart($el, 'sup', $doc));
				$dstParent->appendChild($msubsup);
				break;

			case 'sPre':
				$mmulti = $doc->createElementNS(self::MATHML_NS, 'mml:mmultiscripts');
				$mmulti->appendChild(self::wrapChildPart($el, 'e', $doc));
				$mmulti->appendChild($doc->createElementNS(self::MATHML_NS, 'mml:mprescripts'));
				$mmulti->appendChild(self::wrapChildPart($el, 'sub', $doc));
				$mmulti->appendChild(self::wrapChildPart($el, 'sup', $doc));
				$dstParent->appendChild($mmulti);
				break;

			case 'f':
				$type = strtolower(self::getPropVal($el, 'fPr', 'type') ?? '');
				if ($type === 'lin') {
					$mrow = $doc->createElementNS(self::MATHML_NS, 'mml:mrow');
					$mrow->appendChild(self::wrapChildPart($el, 'num', $doc));
					$mo = $doc->createElementNS(self::MATHML_NS, 'mml:mo');
					$mo->appendChild($doc->createTextNode('/'));
					$mrow->appendChild($mo);
					$mrow->appendChild(self::wrapChildPart($el, 'den', $doc));
					$dstParent->appendChild($mrow);
				} else {
					$mfrac = $doc->createElementNS(self::MATHML_NS, 'mml:mfrac');
					if ($type === 'skw') {
						$mfrac->setAttribute('bevelled', 'true');
					} elseif ($type === 'nobar') {
						$mfrac->setAttribute('linethickness', '0pt');
					}
					$mfrac->appendChild(self::wrapChildPart($el, 'num', $doc));
					$mfrac->appendChild(self::wrapChildPart($el, 'den', $doc));
					$dstParent->appendChild($mfrac);
				}
				break;

			case 'rad':
				$degHide = self::isPropTrue($el, 'radPr', 'degHide');
				$degNode = self::getDirectChild($el, 'deg');
				if ($degHide || $degNode === null || !$degNode->hasChildNodes()) {
					$msqrt = $doc->createElementNS(self::MATHML_NS, 'mml:msqrt');
					$eNode = self::getDirectChild($el, 'e');
					if ($eNode !== null) {
						self::convertChildren($eNode, $msqrt, $doc);
					}
					$dstParent->appendChild($msqrt);
				} else {
					$mroot = $doc->createElementNS(self::MATHML_NS, 'mml:mroot');
					$mroot->appendChild(self::wrapChildPart($el, 'e', $doc));
					$mroot->appendChild(self::wrapChildPart($el, 'deg', $doc));
					$dstParent->appendChild($mroot);
				}
				break;

			case 'nary':
				$outerRow = $doc->createElementNS(self::MATHML_NS, 'mml:mrow');
				$chr = self::getPropVal($el, 'naryPr', 'chr');
				if ($chr === null || $chr === '') {
					$chr = "\u{2211}";
				}
				$limLoc = strtolower(self::getPropVal($el, 'naryPr', 'limLoc') ?? 'undovr');
				$subHide = self::isPropTrue($el, 'naryPr', 'subHide');
				$supHide = self::isPropTrue($el, 'naryPr', 'supHide');
				$grow = self::isPropTrue($el, 'naryPr', 'grow');

				$mo = $doc->createElementNS(self::MATHML_NS, 'mml:mo');
				$mo->setAttribute('stretchy', $grow ? 'true' : 'false');
				$mo->appendChild($doc->createTextNode($chr));

				$useSubSup = ($limLoc === 'subsup');
				if ($subHide && $supHide) {
					$outerRow->appendChild($mo);
				} elseif ($subHide) {
					$tag = $useSubSup ? 'mml:msup' : 'mml:mover';
					$limEl = $doc->createElementNS(self::MATHML_NS, $tag);
					$limEl->appendChild($mo);
					$limEl->appendChild(self::wrapChildPart($el, 'sup', $doc));
					$outerRow->appendChild($limEl);
				} elseif ($supHide) {
					$tag = $useSubSup ? 'mml:msub' : 'mml:munder';
					$limEl = $doc->createElementNS(self::MATHML_NS, $tag);
					$limEl->appendChild($mo);
					$limEl->appendChild(self::wrapChildPart($el, 'sub', $doc));
					$outerRow->appendChild($limEl);
				} else {
					$tag = $useSubSup ? 'mml:msubsup' : 'mml:munderover';
					$limEl = $doc->createElementNS(self::MATHML_NS, $tag);
					$limEl->appendChild($mo);
					$limEl->appendChild(self::wrapChildPart($el, 'sub', $doc));
					$limEl->appendChild(self::wrapChildPart($el, 'sup', $doc));
					$outerRow->appendChild($limEl);
				}

				$outerRow->appendChild(self::wrapChildPart($el, 'e', $doc));
				$dstParent->appendChild($outerRow);
				break;

			case 'd':
				$mfenced = $doc->createElementNS(self::MATHML_NS, 'mml:mfenced');
				$begChr = self::getPropVal($el, 'dPr', 'begChr');
				$endChr = self::getPropVal($el, 'dPr', 'endChr');
				$sepChr = self::getPropVal($el, 'dPr', 'sepChr');

				if ($begChr !== null && $begChr !== '(') {
					$mfenced->setAttribute('open', $begChr);
				}
				if ($endChr !== null && $endChr !== ')') {
					$mfenced->setAttribute('close', $endChr);
				}
				if ($sepChr === null) {
					$mfenced->setAttribute('separators', '|');
				} elseif ($sepChr !== ',') {
					$mfenced->setAttribute('separators', $sepChr);
				}

				foreach ($el->childNodes as $child) {
					if ($child instanceof \DOMElement && $child->localName === 'e') {
						$mrow = $doc->createElementNS(self::MATHML_NS, 'mml:mrow');
						self::convertChildren($child, $mrow, $doc);
						$mfenced->appendChild($mrow);
					}
				}
				$dstParent->appendChild($mfenced);
				break;

			case 'eqArr':
				$mtable = $doc->createElementNS(self::MATHML_NS, 'mml:mtable');
				foreach ($el->childNodes as $child) {
					if ($child instanceof \DOMElement && $child->localName === 'e') {
						$mtr = $doc->createElementNS(self::MATHML_NS, 'mml:mtr');
						$mtd = $doc->createElementNS(self::MATHML_NS, 'mml:mtd');
						$mrow = $doc->createElementNS(self::MATHML_NS, 'mml:mrow');
						$mrow->appendChild($doc->createElementNS(self::MATHML_NS, 'mml:maligngroup'));
						self::convertChildren($child, $mrow, $doc, true);
						$mtd->appendChild($mrow);
						$mtr->appendChild($mtd);
						$mtable->appendChild($mtr);
					}
				}
				$dstParent->appendChild($mtable);
				break;

			case 'm':
				$mtable = $doc->createElementNS(self::MATHML_NS, 'mml:mtable');
				foreach ($el->childNodes as $mr) {
					if ($mr instanceof \DOMElement && $mr->localName === 'mr') {
						$mtr = $doc->createElementNS(self::MATHML_NS, 'mml:mtr');
						foreach ($mr->childNodes as $cell) {
							if ($cell instanceof \DOMElement && $cell->localName === 'e') {
								$mtd = $doc->createElementNS(self::MATHML_NS, 'mml:mtd');
								$mrow = $doc->createElementNS(self::MATHML_NS, 'mml:mrow');
								self::convertChildren($cell, $mrow, $doc);
								$mtd->appendChild($mrow);
								$mtr->appendChild($mtd);
							}
						}
						$mtable->appendChild($mtr);
					}
				}
				$dstParent->appendChild($mtable);
				break;

			case 'func':
				$mrow = $doc->createElementNS(self::MATHML_NS, 'mml:mrow');
				$mrow->appendChild(self::wrapChildPart($el, 'fName', $doc));
				$mo = $doc->createElementNS(self::MATHML_NS, 'mml:mo');
				$mo->appendChild($doc->createTextNode("\u{2061}"));
				$mrow->appendChild($mo);
				$mrow->appendChild(self::wrapChildPart($el, 'e', $doc));
				$dstParent->appendChild($mrow);
				break;

			case 'limLow':
				$munder = $doc->createElementNS(self::MATHML_NS, 'mml:munder');
				$munder->appendChild(self::wrapChildPart($el, 'e', $doc));
				$munder->appendChild(self::wrapChildPart($el, 'lim', $doc));
				$dstParent->appendChild($munder);
				break;

			case 'limUpp':
				$mover = $doc->createElementNS(self::MATHML_NS, 'mml:mover');
				$mover->appendChild(self::wrapChildPart($el, 'e', $doc));
				$mover->appendChild(self::wrapChildPart($el, 'lim', $doc));
				$dstParent->appendChild($mover);
				break;

			case 'acc':
				$mover = $doc->createElementNS(self::MATHML_NS, 'mml:mover');
				$mover->setAttribute('accent', 'true');
				$mover->appendChild(self::wrapChildPart($el, 'e', $doc));
				$chr = self::getPropVal($el, 'accPr', 'chr');
				if ($chr === null || $chr === '') {
					$chr = '^';
				}
				$mo = $doc->createElementNS(self::MATHML_NS, 'mml:mo');
				$mo->appendChild($doc->createTextNode($chr));
				$mover->appendChild($mo);
				$dstParent->appendChild($mover);
				break;

			case 'bar':
				$pos = strtolower(self::getPropVal($el, 'barPr', 'pos') ?? 'bot');
				if ($pos === 'top') {
					$mover = $doc->createElementNS(self::MATHML_NS, 'mml:mover');
					$mover->setAttribute('accent', 'false');
					$mover->appendChild(self::wrapChildPart($el, 'e', $doc));
					$mo = $doc->createElementNS(self::MATHML_NS, 'mml:mo');
					$mo->appendChild($doc->createTextNode("\u{00AF}"));
					$mover->appendChild($mo);
					$dstParent->appendChild($mover);
				} else {
					$munder = $doc->createElementNS(self::MATHML_NS, 'mml:munder');
					$munder->setAttribute('underaccent', 'false');
					$munder->appendChild(self::wrapChildPart($el, 'e', $doc));
					$mo = $doc->createElementNS(self::MATHML_NS, 'mml:mo');
					$mo->appendChild($doc->createTextNode('_'));
					$munder->appendChild($mo);
					$dstParent->appendChild($munder);
				}
				break;

			case 'groupChr':
				$pos = strtolower(self::getPropVal($el, 'groupChrPr', 'pos') ?? 'bot');
				$chr = self::getPropVal($el, 'groupChrPr', 'chr') ?? "\u{23DF}";
				$mo = $doc->createElementNS(self::MATHML_NS, 'mml:mo');
				$mo->appendChild($doc->createTextNode($chr));
				if ($pos === 'top') {
					$mover = $doc->createElementNS(self::MATHML_NS, 'mml:mover');
					$mover->setAttribute('accent', 'false');
					$mover->appendChild(self::wrapChildPart($el, 'e', $doc));
					$mover->appendChild($mo);
					$dstParent->appendChild($mover);
				} else {
					$munder = $doc->createElementNS(self::MATHML_NS, 'mml:munder');
					$munder->setAttribute('accentunder', 'false');
					$munder->appendChild(self::wrapChildPart($el, 'e', $doc));
					$munder->appendChild($mo);
					$dstParent->appendChild($munder);
				}
				break;

			case 'borderBox':
				$menclose = $doc->createElementNS(self::MATHML_NS, 'mml:menclose');
				$eNode = self::getDirectChild($el, 'e');
				if ($eNode !== null) {
					self::convertChildren($eNode, $menclose, $doc);
				}
				$dstParent->appendChild($menclose);
				break;

			case 'r':
				self::convertRun($el, $dstParent, $doc, $inEqArr);
				break;
		}
	}

	private static function convertRun(\DOMElement $rEl, \DOMElement $dstParent, \DOMDocument $doc, bool $inEqArr = false): void {
		$nor = self::isPropTrue($rEl, 'rPr', 'nor');
		$sty = self::getPropVal($rEl, 'rPr', 'sty');
		$scr = self::getPropVal($rEl, 'rPr', 'scr');

		$text = '';
		foreach ($rEl->childNodes as $child) {
			if ($child instanceof \DOMElement && $child->localName === 't') {
				$text .= $child->textContent;
			}
		}
		if ($text === '') {
			return;
		}

		if ($nor) {
			$mtext = $doc->createElementNS(self::MATHML_NS, 'mml:mtext');
			$mtext->appendChild($doc->createTextNode(str_replace(' ', "\u{00A0}", $text)));
			$dstParent->appendChild($mtext);
			return;
		}

		$chars = preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY);
		$len = count($chars);
		$i = 0;
		$alignMark = true;

		while ($i < $len) {
			$ch = $chars[$i];
			if ($inEqArr && $ch === '&') {
				$tag = $alignMark ? 'mml:malignmark' : 'mml:maligngroup';
				$dstParent->appendChild($doc->createElementNS(self::MATHML_NS, $tag));
				$alignMark = !$alignMark;
				$i++;
				continue;
			}

			if (preg_match('/^[0-9]$/', $ch)) {
				$num = $ch;
				$i++;
				while ($i < $len && preg_match('/^[0-9]$/', $chars[$i])) {
					$num .= $chars[$i];
					$i++;
				}
				$mn = $doc->createElementNS(self::MATHML_NS, 'mml:mn');
				$mn->appendChild($doc->createTextNode($num));
				$dstParent->appendChild($mn);
				continue;
			}

			if (self::isOperatorChar($ch)) {
				$mo = $doc->createElementNS(self::MATHML_NS, 'mml:mo');
				$mo->appendChild($doc->createTextNode($ch));
				$dstParent->appendChild($mo);
				$i++;
				continue;
			}

			$mi = $doc->createElementNS(self::MATHML_NS, 'mml:mi');
			$variant = self::resolveMathVariant($scr, $sty);
			if ($variant !== null && $variant !== 'italic') {
				$mi->setAttribute('mathvariant', $variant);
			}
			$mi->appendChild($doc->createTextNode($ch === ' ' ? "\u{00A0}" : $ch));
			$dstParent->appendChild($mi);
			$i++;
		}
	}

	private static function isOperatorChar(string $ch): bool {
		static $ops = array(
			'+', '-', '=', '<', '>', '/', '*', ',', ';', ':', '!', '?',
			'(', ')', '[', ']', '{', '}', '|', '~', '^', '_',
			"\u{00B1}", "\u{00D7}", "\u{00F7}", "\u{2212}", "\u{2013}", "\u{2014}",
			"\u{2264}", "\u{2265}", "\u{2260}", "\u{2248}", "\u{2261}", "\u{2211}",
			"\u{220F}", "\u{222B}", "\u{2208}", "\u{2209}", "\u{2282}", "\u{2283}",
			"\u{2286}", "\u{2287}", "\u{222A}", "\u{2229}", "\u{2190}", "\u{2192}",
			"\u{2194}", "\u{21D0}", "\u{21D2}", "\u{21D4}", "\u{2200}", "\u{2203}",
			"\u{2202}", "\u{2207}", "\u{221E}", "\u{22C5}", "\u{00B7}",
		);
		return in_array($ch, $ops, true);
	}

	private static function resolveMathVariant(?string $scr, ?string $sty): ?string {
		if ($sty === 'p') {
			return 'normal';
		}
		if ($sty === 'b') {
			return 'bold';
		}
		if ($sty === 'bi') {
			return 'bold-italic';
		}
		if ($scr === 'double-struck') {
			return 'double-struck';
		}
		if ($scr === 'script') {
			return 'script';
		}
		if ($scr === 'fraktur') {
			return 'fraktur';
		}
		if ($scr === 'sans-serif') {
			return 'sans-serif';
		}
		if ($scr === 'monospace') {
			return 'monospace';
		}
		return null;
	}

	private static function wrapChildPart(\DOMElement $parent, string $partLocalName, \DOMDocument $doc): \DOMElement {
		$mrow = $doc->createElementNS(self::MATHML_NS, 'mml:mrow');
		$part = self::getDirectChild($parent, $partLocalName);
		if ($part !== null) {
			self::convertChildren($part, $mrow, $doc);
		}
		return $mrow;
	}

	private static function getDirectChild(\DOMElement $parent, string $localName): ?\DOMElement {
		foreach ($parent->childNodes as $child) {
			if ($child instanceof \DOMElement && $child->localName === $localName) {
				return $child;
			}
		}
		return null;
	}

	private static function getPropVal(\DOMElement $parent, string $prLocalName, string $propLocalName): ?string {
		$pr = self::getDirectChild($parent, $prLocalName);
		if ($pr === null) {
			return null;
		}
		$prop = self::getDirectChild($pr, $propLocalName);
		if ($prop === null) {
			return null;
		}
		if ($prop->hasAttributeNS(self::OMML_NS, 'val')) {
			return $prop->getAttributeNS(self::OMML_NS, 'val');
		}
		if ($prop->hasAttribute('m:val')) {
			return $prop->getAttribute('m:val');
		}
		if ($prop->hasAttribute('val')) {
			return $prop->getAttribute('val');
		}
		return null;
	}

	private static function isPropTrue(\DOMElement $parent, string $prLocalName, string $propLocalName): bool {
		$pr = self::getDirectChild($parent, $prLocalName);
		if ($pr === null) {
			return false;
		}
		$prop = self::getDirectChild($pr, $propLocalName);
		if ($prop === null) {
			return false;
		}
		$val = self::getPropVal($parent, $prLocalName, $propLocalName);
		if ($val === null || $val === '') {
			return true;
		}
		$val = strtolower($val);
		return ($val === '1' || $val === 'on' || $val === 'true');
	}
}

