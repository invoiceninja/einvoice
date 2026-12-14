<?php

namespace InvoiceNinja\EInvoice\Models\Peppol\CodeType;

use Symfony\Component\Serializer\Attribute\SerializedName;

class ResponseCode
{
	/** @var int|string */
	#[SerializedName('#')]
	public int|string $value;

	/** @var int|string */
	#[SerializedName('@listID')]
	public int|string $listID;

	/** @var int|string */
	#[SerializedName('@listAgencyID')]
	public int|string $listAgencyID;

	/** @var int|string */
	#[SerializedName('@listAgencyName')]
	public int|string $listAgencyName;

	/** @var int|string */
	#[SerializedName('@listName')]
	public int|string $listName;

	/** @var int|string */
	#[SerializedName('@listVersionID')]
	public int|string $listVersionID;

	/** @var int|string */
	#[SerializedName('@name')]
	public int|string $name;

	/** @var int|string */
	#[SerializedName('@languageID')]
	public int|string $languageID;

	/** @var int|string */
	#[SerializedName('@listURI')]
	public int|string $listURI;

	/** @var int|string */
	#[SerializedName('@listSchemeURI')]
	public int|string $listSchemeURI;
}
