<?php declare(strict_types=1);

namespace App\Entity\BlockType;

use App\Entity\Image as ImageEntity;
use App\Enum\CmsBlock\CmsBlockType;
use App\Enum\CmsBlock\FieldType;
use App\Enum\CmsBlock\ImageSupport;
use Override;
use Symfony\Component\String\Slugger\AsciiSlugger;

class Text implements BlockType
{
    private const string ANCHOR_PATTERN = '/^[a-z0-9]+(?:-[a-z0-9]+)*$/';

    private function __construct(
        public string $title,
        public string $content,
        public bool $imageRight,
        public ?ImageEntity $image,
        public string $anchor,
    ) {}

    #[Override]
    public static function getCapabilities(): BlockCapabilities
    {
        return new BlockCapabilities(image: ImageSupport::Optional, supportsImageRight: true, isGallery: false);
    }

    #[Override]
    public static function getFieldDefinitions(): array
    {
        return [
            new FieldDefinition('title', FieldType::String, required: false, default: ''),
            new FieldDefinition('content', FieldType::Text, richText: true),
            new FieldDefinition('imageRight', FieldType::Boolean, required: false, default: false),
            new FieldDefinition('anchor', FieldType::String, required: false, default: ''),
        ];
    }

    #[Override]
    public static function fromJson(array $json, ?ImageEntity $image = null): self
    {
        $anchor = (string) ($json['anchor'] ?? '');
        if (preg_match(self::ANCHOR_PATTERN, $anchor) !== 1) {
            $anchor = '';
        }

        return new self($json['title'] ?? '', $json['content'], (bool) ($json['imageRight'] ?? false), $image, $anchor);
    }

    /**
     * @param  iterable<int|string, BlockType> $blocks
     * @return array<int|string, string>
     */
    public static function anchorsFor(iterable $blocks): array
    {
        $texts = [];
        $used = [];
        foreach ($blocks as $key => $block) {
            if (!$block instanceof self) {
                continue;
            }
            $texts[$key] = $block;
            if ($block->anchor !== '') {
                $used[$block->anchor] = true;
            }
        }

        $anchors = [];
        foreach ($texts as $key => $block) {
            if ($block->anchor !== '') {
                $anchors[$key] = $block->anchor;
                continue;
            }

            $slug = $block->titleSlug();
            if ($slug === '') {
                continue;
            }

            $candidate = $slug;
            for ($suffix = 2; isset($used[$candidate]); $suffix++) {
                $candidate = $slug . '-' . $suffix;
            }
            $used[$candidate] = true;
            $anchors[$key] = $candidate;
        }

        return $anchors;
    }

    #[Override]
    public static function getType(): CmsBlockType
    {
        return CmsBlockType::Text;
    }

    #[Override]
    public function toArray(): array
    {
        return [
            'title' => $this->title,
            'content' => $this->content,
            'imageRight' => $this->imageRight,
            'image' => $this->image,
            'anchor' => $this->anchor,
        ];
    }

    private function titleSlug(): string
    {
        return new AsciiSlugger()
            ->slug($this->title)
            ->lower()
            ->toString();
    }
}
