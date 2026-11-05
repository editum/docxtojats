<?php namespace docx2jats\objectModel\body;

/**
 * @file src/docx2jats/objectModel/body/Par.php
 *
 * Copyright (c) 2018-2020 Vitalii Bezsheiko
 * Distributed under the GNU GPL v3.
 *
 * @brief represent paragraph in OOXML, includes: regular paragraph, lists, heading and other paragraph styles
 */

use docx2jats\objectModel\DataObject;
use docx2jats\objectModel\Document;

class Par extends DataObject {
	const DOCX_PAR_REGULAR = 1;
	const DOCX_PAR_HEADING = 2;
	const DOCX_PAR_LIST = 3;
	const DOCX_PAR_REF = 4;
	const DOCX_LIST_START = 'listStart';
	const DOCX_LIST_END = 'listEnd';
	const DOCX_LIST_HAS_SUBLIST = 'hasSublist';
	const DOCX_LIST_ITEM_ID = 'itemId';

	const DOCX_LIST_TYPE_SIMPLE = 0;		// WORD: none, JATS: simple
	const DOCX_LIST_TYPE_UNORDERED = 1;		// JATS: bullet
	const DOCX_LIST_TYPE_ORDERED = 2;		// WORD: decimal, JATS: order
	const DOCX_LIST_TYPE_ALPHA_LOWER = 3;	// WORD: lowerLetter, JATS: alpha-lower
	const DOCX_LIST_TYPE_ALPHA_UPPER = 4;	// WORD: upperLetter, JATS: alpha-upper
	const DOCX_LIST_TYPE_ROMAN_LOWER = 5;	// WORD: lowerRoman, JATS: lower-roman
	const DOCX_LIST_TYPE_ROMAN_UPPER = 6;	// WORD: upperRoman, JATS: upper-roman

	private $type = array(); // const
	private $properties = array();
	private $text = array();
	public static $headings = array("heading", "heading 1", "heading 2", "heading 3", "heading 4", "heading 5", "heading 6", "title");
	public static $bibliography = array("bibliography");

	/* @var $headingLevel int */
	private $headingLevel;

	/* @var $numberingLevel int */
	private $numberingLevel;

	/* @var $numberingId int */
	private $numberingId;

	private $numberingItemProp = array();

	/* @var $numberingType int const DOCX_LIST_TYPE_ */
	private $numberingType;
	private $subNumberingType;

	public $hasBookmarks = false;
	public $fldCharRefPos = array(); // position of bookmarks in the content

	/** @var Formula|null */
	private $standaloneFormula = null;

	public function __construct(\DOMElement $domElement, Document $ownerDocument, DataObject $parent = null) {
		parent::__construct($domElement, $ownerDocument, $parent);
		$this->defineType();
		$this->properties = $this->setProperties('w:pPr/child::node()');
		$this->text = $this->setContent('w:r|w:hyperlink|m:oMathPara|m:oMath');
		$this->type = $this->defineType();
		$this->headingLevel = $this->setHeadingLevel();
		$this->numberingLevel = $this->setNumberingLevel();
		$this->numberingId = $this->setNumberingId();
		$this->numberingItemProp = $this->setNumberingItemProp();
		$this->numberingType = $this->extractNumberingType();
		$this->detectStandaloneFormula();
	}

	/**
	 * If this paragraph consists solely of one or more formulas and an optional trailing equation label (e.g. "(4)"),
	 * promotes it to a standalone display Formula with label.
	 */
	private function detectStandaloneFormula(): void {
		if (
			in_array(self::DOCX_PAR_HEADING, $this->type) ||
			in_array(self::DOCX_PAR_LIST, $this->type) ||
			in_array(self::DOCX_PAR_REF, $this->type)
		) {
			return;
		}

		$formulas = array();
		$trailingText = '';
		$seenTrailingText = false;

		foreach ($this->text as $item) {
			if ($item instanceof Formula) {
				if ($seenTrailingText) {
					// A formula after trailing text means this is mixed inline text and math
					return;
				}
				$formulas[] = $item;
			} elseif ($item instanceof Text) {
				$raw = $item->getContent();
				if (trim($raw) === '') {
					continue;
				}
				if (empty($formulas)) {
					// Non-empty text before the first formula means inline math inside a prose paragraph
					return;
				}
				$seenTrailingText = true;
				$trailingText .= $raw;
			} else {
				// Has Field, Footnote, or Endnote
				return;
			}
		}

		if (empty($formulas)) {
			return;
		}

		$label = null;
		if ($seenTrailingText) {
			if (!preg_match(Formula::LABEL_REGEX, $trailingText)) {
				return;
			}
			$label = preg_replace('/\s+/u', '', trim($trailingText));
		}

		$allMathNodes = array();
		foreach ($formulas as $f) {
			foreach ($f->getMathNodes() as $mNode) {
				$allMathNodes[] = $mNode;
			}
		}

		if (empty($allMathNodes)) {
			return;
		}

		$primary = $formulas[0];
		$primary->setInline(false);
		$primary->setMathNodes($allMathNodes);
		if ($label !== null) {
			$primary->setLabel($label);
		}

		$this->standaloneFormula = $primary;
		$this->text = array($primary);
	}

	public function getStandaloneFormula(): ?Formula {
		return $this->standaloneFormula;
	}

	/**
	 * @return array
	 */
	public function getProperties(): array {
		return $this->properties;
	}

	/**
	 * @return array
	 */
	public function getContent(): array {
		return $this->text;
	}

	/**
	 * @return array
	 */
	public function getType() {
		return $this->type;
	}

	/**
	 * @param string $xpathExpression
	 * @return array
	 * @brief Sets a content for the paragraph: text runs, links and complex fields
	 */
	protected function setContent(string $xpathExpression) {
		$content = array();
		$contentNodes = $this->getXpath()->query($xpathExpression, $this->getDomElement());
		$field = null;
		foreach ($contentNodes as $contentNode) {
			if ($contentNode->nodeName === "w:r") {
				// complex field or text run; complex field spans on several text runs
				if (!$field && Field::complexFieldStarts($contentNode)) {
					$field = new Field($contentNode, $this->getOwnerDocument(), $this);
					$content[] = $field;
				} elseif ($field && !Field::complexFieldLast($contentNode)) {
					$field->addContent($contentNode);
				} elseif ($field && Field::complexFieldLast($contentNode)) {
					$field->addContent($contentNode);

					// record a position of field with a bookmark in an array
					if ($field->getFldCharRefId()) $this->fldCharRefPos[] = count($content)-1;
					$field = null;
				} else {
					$footnotes = $this->getXpath()->query('w:footnoteReference', $contentNode);
					$endnotes = $this->getXpath()->query('w:endnoteReference', $contentNode);
					$mathChildren = $this->getXpath()->query('m:oMathPara|m:oMath', $contentNode);
					// It's a common text node
					if ($footnotes->length == 0 && $endnotes->length == 0 && $mathChildren->length == 0) {
						$text = new Text($contentNode, $this->getOwnerDocument());
						$content[] = $text;
						continue;
					}
					// It may have inline/block math inside the run
					foreach ($mathChildren as $mathChild) {
						$isInline = ($mathChild->localName === 'oMath');
						$content[] = new Formula($mathChild, $this->getOwnerDocument(), $this, $isInline);
					}
					// It may have footnotes
					foreach ($footnotes as $note) {
						$id = $note->getAttribute('w:id');
						if ($note = $this->getOwnerDocument()->getFootnoteContent($id)) {
							$fn = new Footnote($contentNode, $this->getOwnerDocument(), $id, $note);
							$content[] = $fn;
						}
					}
					// It may have endnotes
					foreach ($endnotes as $note) {
						$id = $note->getAttribute('w:id');
						if ($note = $this->getOwnerDocument()->getEndnoteContent($id)) {
							$fn = new Endnote($contentNode, $this->getOwnerDocument(), $id, $note);
							$content[] = $fn;
						}
					}
				}
			} elseif ($contentNode->nodeName === "w:hyperlink") {
				$children = $this->getXpath()->query('child::node()', $contentNode);
				foreach ($children as $child) {
					$href = new Text($child, $this->getOwnerDocument());
					$href->addType($href::DOCX_TEXT_EXTLINK);
					$href->setLink();
					$content[] = $href;
				}
			} elseif ($contentNode->localName === "oMathPara") {
				$content[] = new Formula($contentNode, $this->getOwnerDocument(), $this, false);
			} elseif ($contentNode->localName === "oMath") {
				$content[] = new Formula($contentNode, $this->getOwnerDocument(), $this, true);
			}
		}

		return $content;
	}

	/**
	 * @return array
	 */
	private function defineType() {
		$type = array();
		$styles = $this->getXpath()->query('w:pPr/w:pStyle/@w:val', $this->getDomElement());

		if ($this->isOnlyChildNode($styles) &&
			Document::getBuiltinStyle(Document::DOCX_STYLES_PARAGRAPH, $styles[0]->nodeValue, self::$bibliography)) {

			$type[] = self::DOCX_PAR_REF;
			return $type; // stop if reference
		}

		if ($this->isOnlyChildNode($styles) &&
			Document::getBuiltinStyle(Document::DOCX_STYLES_PARAGRAPH, $styles[0]->nodeValue, self::$headings)) {

			$type[] = self::DOCX_PAR_HEADING;
		}

		//w:numPr node can appear in lists, heading (heading level), text corrections -> with a child ins with the name of the editor, etc...
		$numberingNode = $this->getXpath()->query('w:pPr/w:numPr', $this->getDomElement());
		if ($this->isOnlyChildNode($numberingNode) && !in_array(self::DOCX_PAR_HEADING, $type)) { // do not include headings to lists

			// if w:ilvl is a child, in more other cases it would be a list
			// TODO should other algorithms for list detection be considered?
			$levelNode = $this->getXpath()->query('w:ilvl', $numberingNode[0]);
			if ($this->isOnlyChildNode($levelNode)) {
				$type[] = self::DOCX_PAR_LIST;
			}
		}

		if (empty($type)) {
			$type[] = self::DOCX_PAR_REGULAR;
		}

		return $type;
	}

	/**
	 * @return int $level
	 */
	private function setHeadingLevel() {
		$level = 0;
		$styleString = '';
		if (in_array(self::DOCX_PAR_HEADING, $this->type )) {
			$styles = $this->getXpath()->query('w:pPr/w:pStyle/@w:val', $this->getDomElement());
			$styleString = Document::getBuiltinStyle(Document::DOCX_STYLES_PARAGRAPH, $styles[0]->nodeValue, self::$headings);
		}

		// Not a heading if empty
		if (! empty($styleString)) {
			preg_match_all('/\d+/', $styleString, $matches);
			// Treat headings without a number as the 1st level headings
			$level = empty($matches[0]) ? $level+1 : intval(implode('', $matches[0]));
		}
		return $level;
	}

	/**
	 * @return int
	 */
	public function getHeadingLevel(): int {
		return $this->headingLevel;
	}

	/**
	 * @return int
	 */
	private function setNumberingLevel(): int {
		$numberingLevel = 0;
		$numberString = '';
		if (in_array(self::DOCX_PAR_LIST, $this->type)) {
			$numberNode = $this->getXpath()->query('w:pPr/w:numPr/w:ilvl/@w:val', $this->getDomElement());
			if ($this->isOnlyChildNode($numberNode)) {
				$numberString = $numberNode[0]->nodeValue;
			}
		}

		if (empty($numberString)) return $numberingLevel;

		$numberingLevel = intval($numberString);

		return $numberingLevel;
	}

	/**
	 * @return int
	 */
	public function getNumberingLevel(): int {
		return $this->numberingLevel;
	}

	/**
	 * @return int
	 */
	private function setNumberingId(): int {
		$numberingId = 0;
		$numberString = '';
		if (in_array(self::DOCX_PAR_LIST, $this->type)) {
			$numberNode = $this->getXpath()->query('w:pPr/w:numPr/w:numId/@w:val', $this->getDomElement());
			if ($this->isOnlyChildNode($numberNode)) {
				$numberString = $numberNode[0]->nodeValue;
			}
		}

		if (empty($numberString)) return $numberingId;

		$numberingId = intval($numberString);

		return $numberingId;
	}


	/**
	 * @return int
	 */
	public function getNumberingId(): int {
		return $this->numberingId;
	}

	/**
	 * @return array
	 */
	private function setNumberingItemProp(): array {

		$propArray = array();
		$itemDimensionalId = array_fill(0, $this->getNumberingLevel()+1, 0);

		if (!in_array(self::DOCX_PAR_LIST, $this->getType())) return $propArray;

		$propArray = array(self::DOCX_LIST_START => false, self::DOCX_LIST_END => false, self::DOCX_LIST_HAS_SUBLIST => false, self::DOCX_LIST_ITEM_ID => $itemDimensionalId);

		$numberNode = $this->getXpath()->query('w:pPr/w:numPr/w:ilvl/@w:val', $this->getDomElement())[0];
		$number = intval($numberNode->nodeValue);

		// Properties based on the previous node's level
		$prevNumberNode = $this->getXpath()->query('preceding-sibling::w:p[1]/w:pPr/w:numPr/w:ilvl/@w:val', $this->getDomElement());
		if ($this->isOnlyChildNode($prevNumberNode)) {
			$prevNumber =  intval($prevNumberNode[0]->nodeValue);
			if ($prevNumber < $number) $propArray[self::DOCX_LIST_START] = true;
		} else {
			$propArray[self::DOCX_LIST_START] = true;
		}

		// Properties based on the following node's level
		$nextNumberNode = $this->getXpath()->query('following-sibling::w:p[1]/w:pPr/w:numPr/w:ilvl/@w:val', $this->getDomElement());
		if ($this->isOnlyChildNode($nextNumberNode)) {
			$nextNumber = intval($nextNumberNode[0]->nodeValue);
			if ($nextNumber < $number) $propArray[self::DOCX_LIST_END] = true;
			if ($nextNumber > $number) {
				$propArray[self::DOCX_LIST_HAS_SUBLIST] = true;
				$nextListItem = $this->getXpath()->query('following-sibling::w:p[1]', $this->getDomElement());
				$this->subNumberingType = $this->extractNumberingType($nextListItem[0]);
			}
		} else {
			$propArray[self::DOCX_LIST_END] = true;
		}

		// Determining dimensional ID based on Node's level and the number of preceding nodes on the same level and levels above

		$numberingLevel = $this->getNumberingLevel();
		while (!($numberingLevel < 0)) {
			$previousSiblingSameList = $this->getXpath()->query('preceding-sibling::w:p/w:pPr/w:numPr/w:numId[@w:val="' . $this->getNumberingId() . '"]', $this->getDomElement());
			$countSameLevel = 0;
			if (count($previousSiblingSameList) > 0) {
				foreach ($previousSiblingSameList as $sameListItem) {
					$previousSiblingSameId = $this->getXpath()->query('parent::w:numPr/w:ilvl[@w:val="' . $numberingLevel . '"]', $sameListItem);
					if ($this->isOnlyChildNode($previousSiblingSameId)) $countSameLevel++;
				}
			}

			$itemDimensionalId[$numberingLevel] = $countSameLevel;
			$numberingLevel--;
		}

		$propArray[self::DOCX_LIST_ITEM_ID] = $itemDimensionalId;

		return $propArray;
	}

	public function getNumberingItemProp() {
		return $this->numberingItemProp;
	}

	private function extractNumberingType($domElement = null): int {
		$numberingType = self::DOCX_LIST_TYPE_UNORDERED;
		$numberingPrNode = null;
		if ($domElement === null) $domElement = $this->getDomElement();
		if (in_array(self::DOCX_PAR_LIST, $this->type)) {
			$numberingPrNode = $this->getXpath()->query("w:pPr/w:numPr", $domElement);
		} else {
			// shouldn't be true; keeping if other algorithm for numbering detection would be used
			return $numberingType;
		}

		if ($numberingPrNode->count() == 0) return $numberingType;

		$lvl = $this->getXpath()->query("w:ilvl/@w:val", $numberingPrNode[0]);

		if ($lvl->count() == 0) return $numberingType;

		$id = $this->getXpath()->query("w:numId/@w:val", $numberingPrNode[0]);

		if ($id->count() == 0) return $numberingType;

		$type = Document::getNumberingTypeById($id[0]->nodeValue, $lvl[0]->nodeValue);

		/* @brief style markers for unordered lists according to OOXML specifications, see: http://officeopenxml.com/WPnumbering-numFmt.php
		 * Jats equivalents according to: https://jats.nlm.nih.gov/archiving/tag-library/1.1/attribute/list-type.html
		 */
		switch ($type) {
			case '':
			case 'none':
				$numberingType = self::DOCX_LIST_TYPE_SIMPLE;
				break;
			case 'bullet':
			case 'chicago':
				$numberingType = self::DOCX_LIST_TYPE_UNORDERED;
				break;
			case 'lowerLetter':
				$numberingType = self::DOCX_LIST_TYPE_ALPHA_LOWER;
				break;
			case 'lowerRoman':
				$numberingType = self::DOCX_LIST_TYPE_ROMAN_LOWER;
				break;
			case 'upperLetter':
				$numberingType = self::DOCX_LIST_TYPE_ALPHA_UPPER;
				break;
			case 'upperRoman':
				$numberingType = self::DOCX_LIST_TYPE_ROMAN_UPPER;
				break;
			// decimal, decimalEnclosedCircle, decimalEnclosedFullstop, decimalZero, cardinalText, ordinalText
			default:
				$numberingType = self::DOCX_LIST_TYPE_ORDERED;
				break;
		}
		return $numberingType;
	}

	/**
	 * @return int
	 */
	public function getNumberingType(): int {
		return $this->numberingType;
	}

	public function toString(): string {
		$text = '';
		foreach ($this->getContent() as $content) {
			$class = get_class($content);
			if ($class !== 'docx2jats\objectModel\body\Text' && $class !== 'docx2jats\objectModel\body\Formula') continue;
			$text .= $content->getContent();
		}
		return $text;
	}

	public function getSubNumberingType() {
		return $this->subNumberingType;
	}
}
