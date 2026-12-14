<?php

declare(strict_types=1);

namespace Mizbanha\FilamentMediaLibrary\RichEditor;

use Filament\Actions\Action;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\RichEditor\EditorCommand;
use Filament\Forms\Components\RichEditor\Plugins\Contracts\RichContentPlugin;
use Filament\Forms\Components\RichEditor\RichEditorTool;
use Filament\Forms\Components\Select;
use Filament\Support\Enums\Width;
use Mizbanha\FilamentMediaLibrary\Forms\MediaPickerField;
use Mizbanha\FilamentMediaLibrary\MediaLibrary;

/**
 * "Insert from library" in Filament's rich editor: images go in at a chosen
 * size with their alt text (the editor's language), other files as links.
 *
 *   RichEditor::make('content')
 *       ->plugins([MediaLibraryRichContentPlugin::make()])
 *       ->toolbarButtons([['bold', 'italic', 'link'], ['mediaLibrary']])
 */
final class MediaLibraryRichContentPlugin implements RichContentPlugin
{
    /** @var list<string>|null */
    private ?array $acceptedTypes = null;

    public static function make(): self
    {
        return new self;
    }

    /** @param  list<string>  $types */
    public function acceptedTypes(array $types): self
    {
        $this->acceptedTypes = $types;

        return $this;
    }

    public function getTipTapPhpExtensions(): array
    {
        return [];
    }

    public function getTipTapJsExtensions(): array
    {
        return [];
    }

    public function getEditorTools(): array
    {
        return [
            RichEditorTool::make('mediaLibrary')
                ->label(trans('media-library::media-library.rich_editor.insert'))
                ->icon('heroicon-o-photo')
                ->action(),
        ];
    }

    public function getEditorActions(): array
    {
        $sizes = ['original' => trans('media-library::media-library.rich_editor.original')]
            + collect((array) config('media-library.conversions', []))->keys()->mapWithKeys(fn (string $name): array => [$name => ucfirst($name)])->all();

        return [
            Action::make('mediaLibrary')
                ->modalHeading(trans('media-library::media-library.rich_editor.insert'))
                ->modalWidth(Width::Large)
                ->schema([
                    MediaPickerField::make('media')
                        ->hiddenLabel()
                        ->multiple()
                        ->acceptedTypes($this->acceptedTypes)
                        ->required(),
                    Select::make('size')
                        ->label(trans('media-library::media-library.rich_editor.size'))
                        ->options($sizes)
                        ->default(array_key_exists('large', $sizes) ? 'large' : 'original')
                        ->selectablePlaceholder(false),
                ])
                ->action(function (array $arguments, array $data, RichEditor $component): void {
                    $content = [];

                    foreach (MediaLibrary::resolveMany((array) ($data['media'] ?? [])) as $media) {

                        $content[] = MediaLibrary::isImage($media)
                            ? ['type' => 'image', 'attrs' => [
                                'src' => ($data['size'] ?? 'original') === 'original' ? MediaLibrary::url($media) : MediaLibrary::conversionUrl($media, (string) $data['size']),
                                'alt' => MediaLibrary::altText($media, app()->getLocale()) ?: (string) $media->getAttribute('alt_text'),
                            ]]
                            : ['type' => 'paragraph', 'content' => [[
                                'type' => 'text',
                                'text' => MediaLibrary::label($media),
                                'marks' => [['type' => 'link', 'attrs' => ['href' => MediaLibrary::url($media), 'target' => '_blank']]],
                            ]]];
                    }

                    if ($content === []) {
                        return;
                    }

                    $component->runCommands(
                        [EditorCommand::make('insertContent', arguments: [$content])],
                        editorSelection: $arguments['editorSelection'] ?? null,
                    );
                }),
        ];
    }
}
