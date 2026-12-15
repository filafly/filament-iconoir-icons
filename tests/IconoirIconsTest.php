<?php

namespace Filafly\Icons\Iconoir\Tests;

use BladeUI\Icons\Factory;
use Filafly\Icons\Iconoir\Enums\Iconoir;
use Filafly\Icons\Iconoir\Enums\IconoirStyle;
use Filafly\Icons\Iconoir\IconoirIcons;
use Filament\Facades\Filament;
use Filament\Panel;
use Filament\Support\Enums\IconSize;
use Filament\Support\Facades\FilamentIcon;
use Filament\Support\Icons\IconManager;
use Filament\Tables\View\TablesIconAlias;
use InvalidArgumentException;
use ReflectionClass;

class IconoirIconsTest extends TestCase
{
    /**
     * Rich editor buttons Iconoir has no distinct icon for (headings, sub/superscript, and
     * table/grid insert-before/after and delete-row/column, which would look identical).
     * Filament draws these with its own fi-o-* glyphs (not Heroicons), which stay distinct.
     */
    private const UNMAPPED = [
        'forms:components.rich-editor.toolbar.h1',
        'forms:components.rich-editor.toolbar.h2',
        'forms:components.rich-editor.toolbar.h3',
        'forms:components.rich-editor.toolbar.h4',
        'forms:components.rich-editor.toolbar.h5',
        'forms:components.rich-editor.toolbar.h6',
        'forms:components.rich-editor.toolbar.subscript',
        'forms:components.rich-editor.toolbar.superscript',
        'forms:components.rich-editor.toolbar.grid_add_column_after',
        'forms:components.rich-editor.toolbar.grid_add_column_before',
        'forms:components.rich-editor.toolbar.table_add_column_after',
        'forms:components.rich-editor.toolbar.table_add_column_before',
        'forms:components.rich-editor.toolbar.table_add_row_after',
        'forms:components.rich-editor.toolbar.table_add_row_before',
        'forms:components.rich-editor.toolbar.table_delete_column',
        'forms:components.rich-editor.toolbar.table_delete_row',
        'forms:components.rich-editor.toolbar.table_toggle_header_row',
    ];

    /**
     * Every alias Filament defines in its *IconAlias classes, read from the installed version.
     *
     * @return array<string, string> constant => alias
     */
    public static function filamentAliases(): array
    {
        $aliases = [];

        foreach (glob(dirname(__DIR__).'/vendor/filament/*/src/View/*IconAlias.php') as $file) {
            preg_match('/^namespace\s+([^;]+);/m', file_get_contents($file), $matches);
            $class = $matches[1].'\\'.basename($file, '.php');

            foreach ((new ReflectionClass($class))->getConstants() as $name => $alias) {
                $aliases[class_basename($class).'::'.$name] = $alias;
            }
        }

        return $aliases;
    }

    /**
     * Filament's own alias normalization, or the alias unchanged on 4.0 and 4.1,
     * which have no normalizeAlias() and no renamed keys.
     */
    private static function normalize(string $alias): string
    {
        return method_exists(IconManager::class, 'normalizeAlias')
            ? IconManager::normalizeAlias($alias)
            : $alias;
    }

    /** @return array<string, Iconoir> */
    private function iconMap(): array
    {
        $property = (new ReflectionClass(IconoirIcons::class))->getProperty('iconMap');

        return $property->getValue(new IconoirIcons);
    }

    public function test_it_finds_filaments_alias_classes(): void
    {
        // Filament 4.0 defines 141; later releases add more.
        $this->assertGreaterThan(100, count(self::filamentAliases()));
    }

    public function test_every_filament_alias_is_mapped(): void
    {
        $mapped = array_map(self::normalize(...), array_keys($this->iconMap()));

        $missing = array_filter(
            self::filamentAliases(),
            fn (string $alias): bool => ! in_array(self::normalize($alias), $mapped, true) && ! in_array($alias, self::UNMAPPED, true),
        );

        $this->assertSame([], $missing, 'Filament aliases with no Iconoir icon: '.implode(', ', array_keys($missing)));
    }

    public function test_icons_are_mapped_to_their_regular_version(): void
    {
        foreach ($this->iconMap() as $alias => $icon) {
            $this->assertInstanceOf(Iconoir::class, $icon, "{$alias} is not mapped to an Iconoir case");
            $this->assertFalse(str_ends_with($icon->value, '-solid'), "{$alias} is mapped to a solid icon");
        }
    }

    public function test_every_enum_case_has_an_svg_in_blade_iconoir(): void
    {
        $factory = app(Factory::class);
        $missing = [];

        foreach (Iconoir::cases() as $case) {
            try {
                $factory->svg($case->getIconForSize(IconSize::Medium));
            } catch (\Throwable) {
                $missing[] = $case->value;
            }
        }

        $this->assertSame([], $missing, 'Enum cases with no SVG: '.implode(', ', $missing));
    }

    public function test_enum_cases_resolve_to_the_iconoir_blade_prefix(): void
    {
        $this->assertSame('iconoir-trash', Iconoir::Trash->getIconForSize(IconSize::Small));
        $this->assertSame('iconoir-trash-solid', Iconoir::TrashSolid->getIconForSize(IconSize::Large));
    }

    public function test_registering_replaces_filaments_icons_with_regular_icons(): void
    {
        IconoirIcons::make()->registerIcons();

        $this->assertSame('iconoir-search', FilamentIcon::resolve('panels::global-search.field'));
        $this->assertSame('iconoir-trash', FilamentIcon::resolve('actions::delete-action'));
        $this->assertSame('iconoir-text', FilamentIcon::resolve(TablesIconAlias::FILTERS_QUERY_BUILDER_CONSTRAINTS_TEXT));

        foreach (array_diff(self::filamentAliases(), self::UNMAPPED) as $constant => $alias) {
            $this->assertNotNull(FilamentIcon::resolve($alias), "{$constant} resolves to nothing");
            $this->assertStringStartsWith('iconoir-', FilamentIcon::resolve($alias), "{$constant} is not a Iconoir icon");
        }
    }

    public function test_solid_switches_every_icon_that_has_a_solid_version(): void
    {
        IconoirIcons::make()->solid()->registerIcons();

        $this->assertSame('iconoir-trash-solid', FilamentIcon::resolve('actions::delete-action'));
        $this->assertSame('iconoir-home', FilamentIcon::resolve('panels::pages.dashboard.navigation-item'));

        foreach ($this->iconMap() as $alias => $icon) {
            $expected = Iconoir::tryFrom("{$icon->value}-solid") ?? $icon;

            $this->assertSame("iconoir-{$expected->value}", FilamentIcon::resolve($alias), "{$alias} did not switch to solid");
        }
    }

    public function test_style_can_be_overridden_per_alias_and_per_icon_without_a_global_style(): void
    {
        IconoirIcons::make()
            ->overrideStyleForAlias('actions::delete-action', IconoirStyle::Solid)
            ->overrideStyleForIcon(Iconoir::Eye, 'solid')
            ->registerIcons();

        $this->assertSame('iconoir-trash-solid', FilamentIcon::resolve('actions::delete-action'));
        $this->assertSame('iconoir-trash', FilamentIcon::resolve('actions::force-delete-action'));
        $this->assertSame('iconoir-eye-solid', FilamentIcon::resolve('actions::view-action'));
        $this->assertSame('iconoir-home', FilamentIcon::resolve('panels::pages.dashboard.navigation-item'));
    }

    public function test_aliases_and_icons_can_be_overridden(): void
    {
        IconoirIcons::make()
            ->overrideAlias('actions::delete-action', Iconoir::Erase)
            ->overrideIcons([Iconoir::Search->value => Iconoir::SearchWindow])
            ->registerIcons();

        $this->assertSame('iconoir-erase', FilamentIcon::resolve('actions::delete-action'));
        $this->assertSame('iconoir-trash', FilamentIcon::resolve('actions::force-delete-action'));
        $this->assertSame('iconoir-search-window', FilamentIcon::resolve('tables::search-field'));
    }

    public function test_unknown_styles_are_rejected(): void
    {
        $this->assertSame(['regular', 'solid'], IconoirIcons::make()->getAvailableStyleNames());

        $this->expectException(InvalidArgumentException::class);

        IconoirIcons::make()->style('outline');
    }

    public function test_the_plugin_registers_icons_when_a_panel_boots(): void
    {
        $panel = Panel::make()->id('admin')->default()->plugin(IconoirIcons::make()->solid());
        Filament::registerPanel($panel);

        $panel->boot();

        $this->assertSame('iconoir-trash-solid', FilamentIcon::resolve('actions::delete-action'));
    }
}
