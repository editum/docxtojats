<?php namespace docx2jats\objectModel\body;

/**
 * @file src/docx2jats/objectModel/body/Formula.php
 *
 * Distributed under the GNU GPL v3.
 *
 * @brief represents an OOXML mathematical formula (m:oMath, m:oMathPara, or 1-row equation layout table)
 */

use docx2jats\objectModel\DataObject;
use docx2jats\objectModel\Document;

class Formula extends DataObject {
	const LABEL_REGEX = '/^\s*(?:\(\s*[A-Za-z0-9]+(?:[.\-][A-Za-z0-9]+)*\s*\)|\[\s*[A-Za-z0-9]+(?:[.\-][A-Za-z0-9]+)*\s*\])\s*$/u';

	/** @var bool */
	private $inline;

	/** @var \DOMElement[] */
	private $mathNodes = array();

	/** @var array<int, array{type: string, node?: \DOMElement, text?: string}> */
	private $items = array();

	/** @var string|null */
	private $label = null;

	/** @var int */
	private $formulaId = 0;

	public function __construct(\DOMElement $domElement, Document $ownerDocument, DataObject $parent = null, bool $inline = true) {
		parent::__construct($domElement, $ownerDocument, $parent);
		$this->inline = $inline;
		$this->mathNodes = $this->extractMathNodes($domElement);
		foreach ($this->mathNodes as $mathNode) {
			$this->items[] = array('type' => 'math', 'node' => $mathNode);
		}
	}

	/**
	 * Detects if a <w:tbl> is a 1-row layout table used to position a display formula and its right-aligned label (e.g. "(4)").
	 *
	 * @param \DOMElement $tblElement
	 * @param Document $ownerDocument
	 * @param DataObject|null $parent
	 * @return self|null
	 */
	public static function fromEquationTable(\DOMElement $tblElement, Document $ownerDocument, DataObject $parent = null): ?self {
		$xpath = Document::$xpath;
		if (!$xpath) {
			return null;
		}

		$rows = $xpath->query('w:tr', $tblElement);
		if (!$rows || $rows->length !== 1) {
			return null;
		}

		$cells = $xpath->query('w:tc', $rows->item(0));
		if (!$cells || ($cells->length !== 2 && $cells->length !== 3)) {
			return null;
		}

		if ($cells->length === 3) {
			$firstCell = $cells->item(0);
			if (
				trim($firstCell->textContent) !== '' ||
				$xpath->query('.//m:oMath|.//w:drawing|.//w:tbl', $firstCell)->length > 0
			) {
				return null;
			}
			$formulaCell = $cells->item(1);
			$labelCell = $cells->item(2);
		} else {
			$formulaCell = $cells->item(0);
			$labelCell = $cells->item(1);
		}

		if (!$formulaCell instanceof \DOMElement || !$labelCell instanceof \DOMElement) {
			return null;
		}

		// Formula cell must contain at least one <m:oMath> and no images or non-empty nested tables
		if (
			$xpath->query('.//m:oMath', $formulaCell)->length === 0 ||
			$xpath->query('.//w:drawing|.//w:tbl[normalize-space() != "" or .//m:oMath or .//w:drawing]', $formulaCell)->length > 0
		) {
			return null;
		}

		// Label cell must not contain formulas, images or nested tables, and must be empty or match an equation number like "(4)"
		if ($xpath->query('.//m:oMath|.//w:drawing|.//w:tbl', $labelCell)->length > 0) {
			return null;
		}

		$labelText = trim($labelCell->textContent);
		if ($labelText !== '' && !preg_match(self::LABEL_REGEX, $labelText)) {
			return null;
		}

		$items = array();
		$mathNodes = array();
		foreach ($xpath->query('w:p', $formulaCell) as $pNode) {
			if (!$pNode instanceof \DOMElement) {
				continue;
			}
			$pMathNodes = $xpath->query('.//m:oMath[not(ancestor::m:oMath)]', $pNode);
			if ($pMathNodes && $pMathNodes->length > 0) {
				foreach ($pMathNodes as $mNode) {
					if ($mNode instanceof \DOMElement) {
						$mathNodes[] = $mNode;
						$items[] = array('type' => 'math', 'node' => $mNode);
					}
				}
			} else {
				$pText = trim($pNode->textContent);
				if ($pText === '') {
					continue;
				}
				// Allow short connector lines or ellipsis between stacked equations (e.g. "………." or "so:")
				if (mb_strlen($pText) <= 25) {
					$items[] = array('type' => 'text', 'text' => $pText);
				} else {
					return null;
				}
			}
		}

		if (empty($mathNodes)) {
			return null;
		}

		$formula = new self($tblElement, $ownerDocument, $parent, false);
		$formula->mathNodes = $mathNodes;
		$formula->items = $items;
		if ($labelText !== '') {
			$formula->setLabel(preg_replace('/\s+/u', '', $labelText));
		}

		return $formula;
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
			foreach ($this->getXpath()->query('.//m:oMath[not(ancestor::m:oMath)]', $domElement) as $mathNode) {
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

	public function setInline(bool $inline): void {
		$this->inline = $inline;
	}

	public function getLabel(): ?string {
		return $this->label;
	}

	public function setLabel(?string $label): void {
		$this->label = $label;
	}

	public function getFormulaId(): int {
		return $this->formulaId;
	}

	public function setFormulaId(int $formulaId): void {
		$this->formulaId = $formulaId;
	}

	/**
	 * @return \DOMElement[]
	 */
	public function getMathNodes(): array {
		return $this->mathNodes;
	}

	/**
	 * @param \DOMElement[] $mathNodes
	 */
	public function setMathNodes(array $mathNodes): void {
		$this->mathNodes = $mathNodes;
		$this->items = array();
		foreach ($mathNodes as $mathNode) {
			$this->items[] = array('type' => 'math', 'node' => $mathNode);
		}
	}

	/**
	 * @return array<int, array{type: string, node?: \DOMElement, text?: string}>
	 */
	public function getItems(): array {
		return $this->items;
	}

	public function getContent(): string {
		return $this->getDomElement()->textContent;
	}
}
