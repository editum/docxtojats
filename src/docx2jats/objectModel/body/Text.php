<?php namespace docx2jats\objectModel\body;

/**
 * @file src/docx2jats/objectModel/body/Text.php
 *
 * Copyright (c) 2018-2019 Vitalii Bezsheiko
 * Distributed under the GNU GPL v3.
 *
 * @brief represents text with formatting
 */

use docx2jats\objectModel\DataObject;
use docx2jats\objectModel\Document;
use docx2jats\objectModel\SymbolFontMapper;
use docx2jats\objectModel\traits\Bookmarkable;

class Text extends DataObject {

	use Bookmarkable;

	const DOCX_TEXT_BOLD = 1;
	const DOCX_TEXT_ITALIC = 2;
	const DOCX_TEXT_SUPERSCRIPT = 3;
	const DOCX_TEXT_SUBSCRIPT = 4;
	const DOCX_TEXT_STRIKETHROUGH = 5;
	const DOCX_TEXT_EXTLINK = 6;

	private $properties;
	private $text;
	private $type = array();
	private $link;

	public function __construct(\DOMElement $domElement, Document $ownerDocument) {
		parent::__construct($domElement, $ownerDocument);
		$this->properties = $this->setProperties('w:rPr/child::node()');
		$this->text = $this->setText('w:t|w:sym');
		$this->type = $this->setType();
		$this->setBookmarks();
	}

	/**
	 * @return string
	 */

	private function setText(string $xpathExpression) {
		$stringText = '';
		$runFont = SymbolFontMapper::extractRunFont($this->getDomElement(), $this->getXpath());
		$contentNodes = $this->getXpath()->evaluate($xpathExpression, $this->getDomElement());
		/* @var $contentNode \DOMElement */
		foreach ($contentNodes as $contentNode) {
			if ($contentNode->nodeName === 'w:sym') {
				$symFont = $contentNode->hasAttribute('w:font') ? $contentNode->getAttribute('w:font') : $runFont;
				$symChar = $contentNode->hasAttribute('w:char') ? $contentNode->getAttribute('w:char') : '';
				$stringText .= SymbolFontMapper::decodeSym($symFont, $symChar);
			} else {
				$stringText .= SymbolFontMapper::decodeText($contentNode->nodeValue, $runFont);
			}
		}

		return $stringText;
	}

	/**
	 * @return string
	 */
	public function getContent(): string {
		return $this->text;
	}

	/**
	 * @return array
	 */
	public function getProperties(): array {
		return $this->properties;
	}

	/**
	 * For a toggle property, (see ECMA-376 Part 1, 17.7.3), determine
	 * its enabled state.
	 *
	 * @return bool
	 */
	private function togglePropertyEnabled(\DOMElement $property): bool {
		if ($property->hasAttribute('w:val')) {
			$attrValue = $property->getAttribute('w:val');
			return ($attrValue == '1' || $attrValue == 'true');
		} else {
			return true; // No value means it's enabled
		}
	}

	/**
	 * @return array
	 */
	private function setType() {
		$type = array();

		$properties = $this->getXpath()->query('w:rPr/child::node()', $this->getDomElement());
		foreach ($properties as $property) {
			switch($property->nodeName) {
				case "w:b":
					if ($this->togglePropertyEnabled($property)) {
						$type[] = $this::DOCX_TEXT_BOLD;
					}
					break;
				case "w:i":
					if ($this->togglePropertyEnabled($property)) {
						$type[] = $this::DOCX_TEXT_ITALIC;
					}
					break;
				case "w:vertAlign":
					if ($property->hasAttribute('w:val')) {
						$attrValue = $property->getAttribute('w:val');
						if ($attrValue === "superscript") {
							$type[] = $this::DOCX_TEXT_SUPERSCRIPT;
						} elseif ($attrValue === "subscript") {
							$type[] = $this::DOCX_TEXT_SUBSCRIPT;
						}
					}
					break;
				case "w:strike":
					if ($this->togglePropertyEnabled($property)) {
						$type[] = $this::DOCX_TEXT_STRIKETHROUGH;
					}
					break;
			}
		}

		return $type;
	}

	public function addType(string $type): void {
		$this->type[] = $type;
	}

	/**
	 * @return array
	 */
	public function getType(): array {
		return $this->type;
	}

	function setLink(): void {
		$parent = $this->getDomElement()->parentNode;
		if ($parent->tagName == "w:hyperlink") {
			$ref = $parent->getAttribute("r:id");
			// TODO link by other attributes for identification, e.g. w:anchor
			if ($ref) {
				$this->link = Document::getRelationshipById($ref);
			}
		}
	}

	public function getLink(): ?string {
		return $this->link;
	}
}
