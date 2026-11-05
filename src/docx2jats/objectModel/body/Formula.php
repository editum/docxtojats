<?php namespace docx2jats\objectModel\body;

/**
 * @file src/docx2jats/objectModel/body/Formula.php
 *
 * Distributed under the GNU GPL v3.
 *
 * @brief represents an OOXML mathematical formula (m:oMath or m:oMathPara)
 */

use docx2jats\objectModel\DataObject;
use docx2jats\objectModel\Document;

class Formula extends DataObject {
	/** @var bool */
	private $inline;

	/** @var \DOMElement[] */
	private $mathNodes = array();

	public function __construct(\DOMElement $domElement, Document $ownerDocument, DataObject $parent = null, bool $inline = true) {
		parent::__construct($domElement, $ownerDocument, $parent);
		$this->inline = $inline;
		$this->mathNodes = $this->extractMathNodes($domElement);
	}

	/**
	 * @param \DOMElement $domElement
	 * @return \DOMElement[]
	 */
	private function extractMathNodes(\DOMElement $domElement): array {
		if ($domElement->localName === 'oMath') {
			return array($domElement);
		}

		$nodes = array();
		foreach ($this->getXpath()->query('m:oMath', $domElement) as $mathNode) {
			if ($mathNode instanceof \DOMElement) {
				$nodes[] = $mathNode;
			}
		}

		if (empty($nodes)) {
			foreach ($this->getXpath()->query('.//m:oMath', $domElement) as $mathNode) {
				if ($mathNode instanceof \DOMElement) {
					$nodes[] = $mathNode;
				}
			}
		}

		return $nodes;
	}

	public function isInline(): bool {
		return $this->inline;
	}

	/**
	 * @return \DOMElement[]
	 */
	public function getMathNodes(): array {
		return $this->mathNodes;
	}

	public function getContent(): string {
		return $this->getDomElement()->textContent;
	}
}
