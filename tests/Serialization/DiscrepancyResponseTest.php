<?php

namespace InvoiceNinja\EInvoice\Tests\Serialization;

use DOMDocument;
use InvoiceNinja\EInvoice\EInvoice;
use InvoiceNinja\EInvoice\Models\Peppol\CodeType\ResponseCode;
use InvoiceNinja\EInvoice\Models\Peppol\CreditNote;
use InvoiceNinja\EInvoice\Models\Peppol\CreditNoteLine;
use InvoiceNinja\EInvoice\Models\Peppol\IdentifierType\ReferenceID;
use InvoiceNinja\EInvoice\Models\Peppol\Invoice;
use InvoiceNinja\EInvoice\Models\Peppol\ResponseType\DiscrepancyResponse;
use InvoiceNinja\EInvoice\Writer\Peppol;
use PHPUnit\Framework\TestCase;

class DiscrepancyResponseTest extends TestCase
{
    public function testHeaderReasonSurvivesBothJsonRepresentations(): void
    {
        $einvoice = new EInvoice();
        $payload = [
            'CreditNoteTypeCode' => ['value' => '381'],
            'DiscrepancyResponse' => [['ResponseCode' => ['value' => 'DL8.61.1.A']]],
            'BillingReference' => [['InvoiceDocumentReference' => ['ID' => 'INV-001']]],
        ];
        $credit = $einvoice->decode('Peppol', json_encode($payload, JSON_THROW_ON_ERROR));
        $json = $einvoice->encode($credit, 'json');
        $round_trip = $einvoice->decode('Peppol', $json);

        foreach ([$credit, $round_trip] as $document) {
            $this->assertInstanceOf(CreditNote::class, $document);
            $this->assertCount(1, $document->DiscrepancyResponse);
            $response = $document->DiscrepancyResponse[0];
            $this->assertInstanceOf(DiscrepancyResponse::class, $response);
            $this->assertInstanceOf(ResponseCode::class, $response->ResponseCode);
            $this->assertSame('DL8.61.1.A', $response->ResponseCode->value);
            $this->assertSame('INV-001', $document->BillingReference[0]->InvoiceDocumentReference->ID->value);
        }
    }

    public function testPartialCreditSettingsRetainTheReasonWithoutATypeCode(): void
    {
        $einvoice = new EInvoice();
        $credit = $einvoice->decode('Peppol', '{"DiscrepancyResponse":[{"ResponseCode":{"value":"VD"}}]}');
        $this->assertInstanceOf(CreditNote::class, $credit);
        $round_trip = $einvoice->decode('Peppol', $einvoice->encode($credit, 'json'));
        $this->assertSame('VD', $round_trip->DiscrepancyResponse[0]->ResponseCode->value);
        $this->assertStringNotContainsString('BillingReference', $einvoice->encode($round_trip, 'xml'));

        $line_only = $einvoice->decode('Peppol', '{"CreditNoteLine":[{"DiscrepancyResponse":[{"Description":"Returned"}]}]}');
        $line_round_trip = $einvoice->decode('Peppol', $einvoice->encode($line_only, 'json'));
        $this->assertSame('Returned', $line_round_trip->CreditNoteLine[0]->DiscrepancyResponse[0]->Description);

        $invoice = $einvoice->decode('Peppol', '{"InvoiceTypeCode":{"value":"380"},"DiscrepancyResponse":[]}');
        $this->assertInstanceOf(Invoice::class, $invoice);
    }

    public function testHeaderAndLineResponsesFollowUblOrderAndSurviveXml(): void
    {
        $einvoice = new EInvoice();
        $credit = $einvoice->decode('Peppol', file_get_contents(__DIR__ . '/../Data/samples/creditnote1.xml'), 'xml');
        $this->assertStringNotContainsString('DiscrepancyResponse', $einvoice->encode($credit, 'xml'));

        $settings = $einvoice->denormalize([
            'InvoicePeriod' => [['StartDate' => '2001-11-01']],
            'DiscrepancyResponse' => [[
                'ReferenceID' => ['value' => '00123', 'schemeID' => '0088'],
                'ResponseCode' => ['value' => 'DL8.61.1.A'],
            ]],
            'OrderReference' => ['ID' => 'PO-1'],
            'CreditNoteLine' => [[
                'OrderLineReference' => [['LineID' => 'L-1']],
                'DiscrepancyResponse' => [
                    [
                        'ReferenceID' => ['value' => 'REF-1', 'schemeID' => 'local'],
                        'ResponseCode' => ['value' => 'RETURN', 'listID' => 'internal'],
                        'Description' => ['First', 'Second'],
                        'EffectiveDate' => '2001-11-16',
                        'EffectiveTime' => '12:30:00+04:00',
                        'Status' => [['StatusReason' => 'Returned']],
                    ],
                    ['Description' => ['Another reason']],
                ],
                'DespatchLineReference' => [['LineID' => 'D-1']],
            ]],
        ], CreditNote::class);
        $credit->InvoicePeriod = $settings->InvoicePeriod;
        $credit->DiscrepancyResponse = $settings->DiscrepancyResponse;
        $credit->OrderReference = $settings->OrderReference;
        $credit->CreditNoteLine[0]->OrderLineReference = $settings->CreditNoteLine[0]->OrderLineReference;
        $credit->CreditNoteLine[0]->DiscrepancyResponse = $settings->CreditNoteLine[0]->DiscrepancyResponse;
        $credit->CreditNoteLine[0]->DespatchLineReference = $settings->CreditNoteLine[0]->DespatchLineReference;

        $fragment = preg_replace('/<\?xml[^?]*\?>/', '', $einvoice->encode($credit, 'xml'));
        $xml = '<CreditNote xmlns="urn:oasis:names:specification:ubl:schema:xsd:CreditNote-2"
            xmlns:cbc="urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2"
            xmlns:cac="urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2">'
            . $fragment . '</CreditNote>';
        $document = new DOMDocument();
        $this->assertTrue($document->loadXML($xml));
        $this->assertTrue($document->schemaValidate(__DIR__ . '/../../src/Standards/FACT1/UBL-CreditNote-2.1.xsd'));
        $this->assertStringContainsString('<cbc:ResponseCode>DL8.61.1.A</cbc:ResponseCode>', $xml);

        $decoded = $einvoice->decode('Peppol', $xml, 'xml');
        $this->assertSame('00123', $decoded->DiscrepancyResponse[0]->ReferenceID->value);
        $this->assertSame('0088', $decoded->DiscrepancyResponse[0]->ReferenceID->schemeID);
        $this->assertSame('DL8.61.1.A', $decoded->DiscrepancyResponse[0]->ResponseCode->value);
        $responses = $decoded->CreditNoteLine[0]->DiscrepancyResponse;
        $this->assertCount(2, $responses);
        $this->assertInstanceOf(ReferenceID::class, $responses[0]->ReferenceID);
        $this->assertSame('REF-1', $responses[0]->ReferenceID->value);
        $this->assertSame('local', $responses[0]->ReferenceID->schemeID);
        $this->assertSame('RETURN', $responses[0]->ResponseCode->value);
        $this->assertSame('internal', $responses[0]->ResponseCode->listID);
        $this->assertSame(['First', 'Second'], $responses[0]->Description);
        $this->assertSame('2001-11-16', $responses[0]->EffectiveDate->format('Y-m-d'));
        $this->assertSame('12:30:00+04:00', $responses[0]->EffectiveTime);
        $this->assertSame('Returned', $responses[0]->Status[0]->StatusReason);
        $this->assertSame(['Another reason'], $responses[1]->Description);
    }

    public function testListUrisAreOnlySerializedOnResponseCode(): void
    {
        $einvoice = new EInvoice();
        $uris = [
            'listURI' => 'https://example.test/list',
            'listSchemeURI' => 'https://example.test/scheme',
        ];
        $response = $einvoice->denormalize([
            'ReferenceID' => ['value' => '00123', 'schemeID' => '0088'] + $uris,
            'ResponseCode' => ['value' => 'VD'] + $uris,
        ], DiscrepancyResponse::class);

        $xml = $einvoice->encode($response, 'xml');
        $this->assertStringContainsString('<cbc:ReferenceID schemeID="0088">00123</cbc:ReferenceID>', $xml);
        $this->assertStringContainsString('listURI="https://example.test/list"', $xml);
        $this->assertStringContainsString('listSchemeURI="https://example.test/scheme"', $xml);
    }

    public function testWriterAndStandaloneLineUseTheSameResponseTypes(): void
    {
        $map = (new Peppol())->classMap;
        $this->assertSame(DiscrepancyResponse::class, $map['DiscrepancyResponse']);
        $this->assertSame(ResponseCode::class, $map['ResponseCode']);
        $this->assertSame(ReferenceID::class, $map['ReferenceID']);
        $line = (new EInvoice())->denormalize([
            'DiscrepancyResponse' => [['ReferenceID' => '00123']],
        ], CreditNoteLine::class);
        $this->assertInstanceOf(DiscrepancyResponse::class, $line->DiscrepancyResponse[0]);
        $this->assertSame('00123', $line->DiscrepancyResponse[0]->ReferenceID->value);
    }
}
