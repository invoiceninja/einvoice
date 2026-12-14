<?php

namespace InvoiceNinja\EInvoice\Models\Peppol\ResponseType;

use DateTime;
use InvoiceNinja\EInvoice\Models\Peppol\CodeType\ResponseCode;
use InvoiceNinja\EInvoice\Models\Peppol\IdentifierType\ReferenceID;
use InvoiceNinja\EInvoice\Models\Peppol\StatusType\Status;
use Symfony\Component\Serializer\Attribute\Context;
use Symfony\Component\Serializer\Attribute\SerializedName;
use Symfony\Component\Serializer\Normalizer\DateTimeNormalizer;

class DiscrepancyResponse
{
	/** @var ReferenceID */
	#[SerializedName('cbc:ReferenceID')]
	public ReferenceID $ReferenceID;

	/** @var ResponseCode */
	#[SerializedName('cbc:ResponseCode')]
	public ResponseCode $ResponseCode;

	/** @var string[]|string */
	#[SerializedName('cbc:Description')]
	public array|string $Description;

	/** @var DateTime */
	#[Context([DateTimeNormalizer::FORMAT_KEY => 'Y-m-d'])]
	#[SerializedName('cbc:EffectiveDate')]
	public DateTime $EffectiveDate;

	/** @var string */
	#[SerializedName('cbc:EffectiveTime')]
	public string $EffectiveTime;

	/** @var Status[] */
	#[SerializedName('cac:Status')]
	public array $Status;
}
