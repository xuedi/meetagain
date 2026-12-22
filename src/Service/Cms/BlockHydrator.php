<?php declare(strict_types=1);

namespace App\Service\Cms;

use App\Entity\BlockType\BlockType;
use App\Entity\Image as ImageEntity;
use App\Enum\CmsBlock\CmsBlockType;
use App\Enum\CmsBlock\FieldType;
use App\Exception\BlockValidationException;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerInterface;

readonly class BlockHydrator
{
    public function __construct(
        #[Target('cmsContent')]
        private HtmlSanitizerInterface $cmsContent,
        private RichTextNormalizer $richTextNormalizer,
    ) {}

    /**
     * @throws BlockValidationException when required fields are missing
     */
    public function hydrate(CmsBlockType $type, array $data, ?ImageEntity $image = null, bool $storedMarkup = false): BlockType
    {
        $blockClass = $type->getBlockClass();
        $definitions = $blockClass::getFieldDefinitions();
        $errors = [];
        $resolved = [];

        foreach ($definitions as $field) {
            if (!array_key_exists($field->name, $data)) {
                if ($field->required && $field->default === null) {
                    $errors[] = sprintf('Missing required field "%s"', $field->name);
                    continue;
                }
                $resolved[$field->name] = $field->default;
                continue;
            }

            $resolved[$field->name] = match ($field->type) {
                FieldType::Boolean => (bool) $data[$field->name],
                FieldType::ImageList => is_array($data[$field->name]) ? $data[$field->name] : [],
                default => (string) $data[$field->name],
            };

            if ($field->richText && is_string($resolved[$field->name])) {
                $html = $this->cmsContent->sanitize($resolved[$field->name]);
                $editorHtml = $storedMarkup ? $this->richTextNormalizer->toEditor($html) : $html;
                $resolved[$field->name] = $this->richTextNormalizer->toStorage($editorHtml);
            }
        }

        if ($errors !== []) {
            throw new BlockValidationException($errors);
        }

        return $blockClass::fromJson(array_merge($data, $resolved), $image);
    }
}
