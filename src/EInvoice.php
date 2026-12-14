<?php
/**
 * Invoice Ninja (https://invoiceninja.com).
 *
 * @link https://github.com/invoiceninja/invoiceninja source repository
 *
 * @copyright Copyright (c) 2024. Invoice Ninja LLC (https://invoiceninja.com)
 *
 * @license https://www.elastic.co/licensing/elastic-license
 */

namespace InvoiceNinja\EInvoice;

use Symfony\Component\Validator\Validation;
use InvoiceNinja\EInvoice\Models\Normalizers\IdentifierDenormalizer;
use InvoiceNinja\EInvoice\Models\Normalizers\DateDenormalizer;
use Symfony\Component\Serializer\Serializer;
use InvoiceNinja\EInvoice\Models\Peppol\Invoice;
use InvoiceNinja\EInvoice\Models\Peppol\CreditNote;
use Symfony\Component\Serializer\Encoder\XmlEncoder;
use Symfony\Component\Serializer\Encoder\JsonEncoder;
use Symfony\Component\PropertyInfo\PropertyInfoExtractor;
use Symfony\Component\PropertyInfo\Extractor\PhpDocExtractor;
use Symfony\Component\Serializer\Normalizer\ObjectNormalizer;
use InvoiceNinja\EInvoice\Models\FatturaPA\FatturaElettronica;
use Symfony\Component\Serializer\Normalizer\ArrayDenormalizer;
use Symfony\Component\Serializer\Normalizer\DateTimeNormalizer;
use Symfony\Component\Serializer\Mapping\Loader\AttributeLoader;
use Symfony\Component\PropertyInfo\Extractor\ReflectionExtractor;
use Symfony\Component\Serializer\Normalizer\AbstractObjectNormalizer;
use Symfony\Component\Serializer\Mapping\Factory\ClassMetadataFactory;
use Symfony\Component\Serializer\NameConverter\MetadataAwareNameConverter;
use Symfony\Component\Validator\ConstraintViolationList;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\Constraints as Assert;

class EInvoice
{
    private mixed $parent_object;

    public function __construct()
    {
    }
    
    /**
     * Validates an object
     *
     * @param  mixed $object
     * @return array
     */
    public function validate(mixed $object): array
    {
        $serializer = $this->getSerializer();

        $object = $serializer->normalize($object);

        $validator = Validation::createValidatorBuilder()
            ->enableAttributeMapping()
            ->getValidator();

        $errors = $validator->validate($object);

        $bag = [];

        foreach ($errors as $error) {
            $bag[$error->getPropertyPath()] = $error->getMessage();
        }

        return $bag;

    }
    
    // /**
    //  * Validate Request
    //  *
    //  * @param  array $payload
    //  * @param  string $class
    //  * @return array
    //  */
    // public function validateRequest(array $payload, string $class): array
    // {
        
    //     $payload = $this->denormalize($payload, $class);

    //     // $payload = $serializer->deserialize(json_encode($payload), $class, 'json');

    //     $validator = Validation::createValidatorBuilder()
    //         ->enableAttributeMapping()
    //         ->getValidator();

    //     $errors = $validator->validate($payload);

    //     $bag = [];

    //     foreach ($errors as $error) {
    //         $bag[$error->getPropertyPath()] = $error->getMessage();
    //     }

    //     return $bag;

    // }


   public function validateRequest(array $data, string $validatorClass)
    {
        try {
            
            $serializer = $this->getSerializer();

            // Enable strict mode for denormalization
            $object = $serializer->denormalize(
                $data, 
                $validatorClass, 
                null, 
                [
                    'disable_type_enforcement' => false,
                    'strict' => true
                ]
            );
            
            $validator = Validation::createValidator();
            $violations = $validator->validate($object);
            return $violations->count() > 0 ? $violations : [];
        } catch (\Throwable $e) {
            $violations = new ConstraintViolationList();
            // Note: Some exceptions may have getPath() method, but Throwable doesn't guarantee it
            // Using empty path as fallback since getPath() is not part of Throwable interface
            $path = '';
            $violations->add(new ConstraintViolation(
                $e->getMessage(),
                null,
                [],
                $data,
                $path,
                $data[$path] ?? []
            ));
            return $violations;
        }
    }


    /**
     * Validate an inner payload using class attributes and explicit groups.
     * Unknown keys remain ignored. Empty groups select Symfony's Default group.
     * Input type errors become violations; programming/configuration errors propagate.
     *
     * @param class-string $target_class
     * @param string[] $groups
     */
    public function validatePayload(array $data, string $target_class, array $groups = []): \Symfony\Component\Validator\ConstraintViolationListInterface
    {
        if (!class_exists($target_class)) {
            throw new \InvalidArgumentException('Unknown validation class: ' . $target_class);
        }
        try {
            $object = $this->denormalize($data, $target_class);
        } catch (\Symfony\Component\Serializer\Exception\NotNormalizableValueException $exception) {
            return new ConstraintViolationList([new ConstraintViolation(
                $exception->getMessage(),
                null,
                [],
                $data,
                $exception->getPath() ?? '',
                null,
                null,
                'einvoice.denormalization.invalid_type'
            )]);
        }

        return Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator()
            ->validate($object, null, $groups === [] ? null : $groups);
    }

    public function denormalize(array $payload, string $class): mixed
    {
        return $this->getSerializer()->denormalize($payload, $class, null, [
            AbstractObjectNormalizer::DISABLE_TYPE_ENFORCEMENT => false,
        ]);
    }

    /**
     * Decodes a document into an object
     *
     * @param  string $standard Peppol / FatturaPA / FACT1
     * @param  string $document The document string
     * @param ?string $format The document encoding ie xml,json
     * @return mixed
     */
    public function decode(string $standard, string $document, ?string $format = 'json')
    {
        $this->resolveStandard($standard, $document, $format);

        $phpDocExtractor = new PhpDocExtractor();
        $reflectionExtractor = new ReflectionExtractor();

        // list of PropertyTypeExtractorInterface (any iterable)
        $typeExtractors = [$reflectionExtractor,$phpDocExtractor];

        // list of PropertyDescriptionExtractorInterface (any iterable)
        $descriptionExtractors = [$phpDocExtractor];

        // list of PropertyInitializableExtractorInterface (any iterable)
        $propertyInitializableExtractors = [$reflectionExtractor];

        $propertyInfo = new PropertyInfoExtractor(
            $propertyInitializableExtractors,
            $descriptionExtractors,
            $typeExtractors,
        );

        $classMetadataFactory = new ClassMetadataFactory(new AttributeLoader());

        $metadataAwareNameConverter = new MetadataAwareNameConverter($classMetadataFactory);

        $normalizer = new ObjectNormalizer($classMetadataFactory, $metadataAwareNameConverter, null, $propertyInfo);

        $normalizers = [new DateDenormalizer(), new DateTimeNormalizer(), new IdentifierDenormalizer($normalizer), $normalizer,  new ArrayDenormalizer()];

        $encoders = [new XmlEncoder(['xml_format_output' => true,\Symfony\Component\Serializer\Normalizer\AbstractObjectNormalizer::SKIP_NULL_VALUES => true]), new JsonEncoder()];

        $serializer = new Serializer($normalizers, $encoders);

        // $document = $serializer->normalize($document, $format, [\Symfony\Component\Serializer\Normalizer\AbstractObjectNormalizer::SKIP_NULL_VALUES => true]);

        $invoice = $serializer->deserialize($document, $this->parent_object, $format, [\Symfony\Component\Serializer\Normalizer\AbstractObjectNormalizer::SKIP_NULL_VALUES => true]);
        
        return $invoice;
        // do i need this?
        // $invoice = $normalizer->normalize($invoice, $format, [AbstractObjectNormalizer::SKIP_NULL_VALUES => true]);
        // return $invoice;

    }

    /**
     * Encodes a document into
     * and output format such as XML / JSON
     *
     * @param  mixed $object
     * @param  string $type 'json', 'xml'
     * @return string
     */
    public function encode(mixed $object, string $type): string
    {

        $serializer = $this->getSerializer();

        $context = [DateTimeNormalizer::FORMAT_KEY => 'Y-m-d', AbstractObjectNormalizer::SKIP_NULL_VALUES => true];

        $object = $serializer->normalize($object, null, [\Symfony\Component\Serializer\Normalizer\AbstractObjectNormalizer::SKIP_NULL_VALUES => true]);

        $object = $this->removeEmptyValues($object);

        $data = $serializer->encode($object, $type, $context);

        return $type == 'xml' ? $this->decorateXml($data) : $data;

    }

    private function removeEmptyValues(array $array): array
    {
        foreach ($array as $key => $value) {
            if (is_array($value)) {
                $array[$key] = $this->removeEmptyValues($value);
                if (empty($array[$key])) {
                    unset($array[$key]);
                }
            } elseif ($value === null || $value === '') {
                unset($array[$key]);
            }
        }
        
        return $array;
    }

    /**
     * DecorateXml
     *
     * Removes unnecessary tags.
     *
     * Also to be used to decorate based on the required standard
     *
     * @param  string $data
     * @return string
     */
    private function decorateXml(string $data): string
    {

        $data = str_replace(['<response>','</response>'], '', $data);
        $data = preg_replace("/(^[\r\n]*|[\r\n]+)[\s\t]*[\r\n]+/", "\n", $data);

        return $data;

    }

    /**
     * Resolve Standard
     *
     * Sets class variables;
     *
     * @param  string $standard
     * @param  string $document The document string for auto-detection
     * @param  string $format The document format (xml/json)
     * @return self
     */
    private function resolveStandard(string $standard, string $document = '', string $format = 'json'): self
    {
        match ($standard) {
            'Peppol', 'FACT1' => $this->parent_object = $this->detectPeppolDocumentType($document, $format),
            'FatturaPA' => $this->parent_object = FatturaElettronica::class,
            default => $this->parent_object = Invoice::class,
        };

        return $this;
    }

    /**
     * Detect Peppol document type (Invoice or CreditNote)
     *
     * @param  string $document The document string
     * @param  string $format The document format (xml/json)
     * @return string
     */
    private function detectPeppolDocumentType(string $document, string $format): string
    {
        if ($format === 'xml') {
            // Check root element name
            if (preg_match('/<CreditNote[^>]*>/i', $document) || preg_match('/<.*:CreditNote[^>]*>/i', $document)) {
                return CreditNote::class;
            }
            // Default to Invoice for XML
            return Invoice::class;
        } else {
            // Accept both application JSON and the prefixed names emitted by encode().
            $data = json_decode($document, true);
            if (isset($data['CreditNoteTypeCode']) || isset($data['cbc:CreditNoteTypeCode'])) {
                return CreditNote::class;
            }
            if (isset($data['InvoiceTypeCode']) || isset($data['cbc:InvoiceTypeCode'])) {
                return Invoice::class;
            }
            // Partial credit settings can precede assignment of a document type code.
            if (isset($data['DiscrepancyResponse']) || isset($data['cac:DiscrepancyResponse'])
                || isset($data['CreditNoteLine']) || isset($data['cac:CreditNoteLine'])) {
                return CreditNote::class;
            }

            return Invoice::class;
        }
    }

    private function getSerializer(): Serializer
    {
                
        $phpDocExtractor = new PhpDocExtractor();
        $reflectionExtractor = new ReflectionExtractor();
        // list of PropertyListExtractorInterface (any iterable)
        $typeExtractors = [$reflectionExtractor,$phpDocExtractor];
        // list of PropertyDescriptionExtractorInterface (any iterable)
        $descriptionExtractors = [$phpDocExtractor];
        // list of PropertyAccessExtractorInterface (any iterable)
        $propertyInitializableExtractors = [$reflectionExtractor];
        $propertyInfo = new PropertyInfoExtractor(
            $propertyInitializableExtractors,
            $descriptionExtractors,
            $typeExtractors,
        );
        $xml_encoder = new XmlEncoder(['xml_format_output' => true, 'remove_empty_tags' => true,]);
        $json_encoder = new JsonEncoder();

        $classMetadataFactory = new ClassMetadataFactory(new AttributeLoader());
        $metadataAwareNameConverter = new MetadataAwareNameConverter($classMetadataFactory);

        $normalizer = new ObjectNormalizer($classMetadataFactory, $metadataAwareNameConverter, null, $propertyInfo);

        $normalizers = [new DateDenormalizer(), new DateTimeNormalizer(), new IdentifierDenormalizer($normalizer), $normalizer,  new ArrayDenormalizer() , ];
        $encoders = [$xml_encoder, $json_encoder];
        $serializer = new Serializer($normalizers, $encoders);

        return $serializer;
    }
}
