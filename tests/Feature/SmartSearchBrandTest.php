<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Services\SmartSearch;
use App\Support\ProductBrand;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SmartSearchBrandTest extends TestCase
{
    use RefreshDatabase;

    public function test_brand_search_mixes_categories_and_shows_brand_categories(): void
    {
        $thermoses = Category::create(['name' => 'Термоси', 'slug' => 'termosy-search']);
        $accessories = Category::create(['name' => 'Аксесуари для термосів', 'slug' => 'termos-aksessuary-search']);
        $mugs = Category::create(['name' => 'Термосклянки', 'slug' => 'termoskliunky-search']);

        foreach (range(1, 12) as $index) {
            Product::create([
                'category_id' => $accessories->id,
                'name' => 'Кришка для термоса Zojirushi SM-WA '.$index,
                'slug' => 'zojirushi-lid-'.$index,
                'brand' => 'Zojirushi',
                'price' => 250,
                'stock' => 4,
            ]);
        }

        $thermos = Product::create([
            'category_id' => $thermoses->id,
            'name' => 'Термос Zojirushi SV-GR50EAA 0.5 л Blue',
            'slug' => 'zojirushi-thermos-blue',
            'brand' => 'Zojirushi',
            'price' => 1930,
            'stock' => 3,
        ]);
        Product::create([
            'category_id' => $thermoses->id,
            'name' => 'Термос Zojirushi SV-GR50EGA 0.5 л Green',
            'slug' => 'zojirushi-thermos-green',
            'brand' => 'Zojirushi',
            'price' => 1930,
            'stock' => 3,
        ]);
        $mug = Product::create([
            'category_id' => $mugs->id,
            'name' => 'Термосклянка Zojirushi SX-JA30 0.3 л',
            'slug' => 'zojirushi-mug',
            'brand' => 'Zojirushi',
            'price' => 890,
            'stock' => 2,
        ]);

        $results = app(SmartSearch::class)->search('zojirushi', 8, 5);
        $productIds = $results['products']->pluck('id');
        $categoryNames = $results['categories']->pluck('name');

        $this->assertTrue($productIds->contains($thermos->id));
        $this->assertTrue($productIds->contains($mug->id));
        $this->assertTrue($results['products']->contains(fn (Product $product): bool => $product->category_id === $accessories->id));
        $this->assertLessThan(
            8,
            $results['products']->where('category_id', $accessories->id)->count(),
        );
        $this->assertTrue($categoryNames->contains('Термоси'));
        $this->assertTrue($categoryNames->contains('Термосклянки'));
        $this->assertTrue($categoryNames->contains('Аксесуари для термосів'));

        $thermosCategory = $results['categories']->firstWhere('name', 'Термоси');
        $this->assertNotNull($thermosCategory);
        $this->assertStringContainsString(
            '/search/'.ProductBrand::slug('Zojirushi'),
            $thermosCategory->search_url,
        );

        $this->getJson(route('search.suggestions', ['q' => 'zojirushi']))
            ->assertOk()
            ->assertJsonFragment(['id' => $thermos->id, 'name' => $thermos->name])
            ->assertJsonFragment(['name' => 'Термоси']);

        $this->get(route('search.index', ['q' => 'zojirushi']))
            ->assertOk()
            ->assertSee('Термос Zojirushi SV-GR50EAA 0.5 л Blue')
            ->assertSee('Термоси')
            ->assertSee('Zojirushi · Термоси');
    }

    public function test_single_word_query_mixes_categories(): void
    {
        $thermoses = Category::create(['name' => 'Термоси', 'slug' => 'termosy-word']);
        $mugs = Category::create(['name' => 'Термосклянки', 'slug' => 'termoskliunky-word']);
        $food = Category::create(['name' => 'Термоси для їжі', 'slug' => 'termosy-yizhi-word']);
        $accessories = Category::create(['name' => 'Аксесуари', 'slug' => 'aksessuary-word']);

        foreach (range(1, 12) as $index) {
            Product::create([
                'category_id' => $accessories->id,
                'name' => 'Кришка для термоса '.$index,
                'slug' => 'lid-word-'.$index,
                'brand' => 'Generic',
                'price' => 250,
                'stock' => 4,
            ]);
        }

        $thermos = Product::create([
            'category_id' => $thermoses->id,
            'name' => 'Термос Stanley Classic 0.5 л',
            'slug' => 'stanley-thermos-word',
            'brand' => 'Stanley',
            'price' => 1930,
            'stock' => 3,
        ]);
        $mug = Product::create([
            'category_id' => $mugs->id,
            'name' => 'Термосклянка Contigo 0.3 л',
            'slug' => 'contigo-mug-word',
            'brand' => 'Contigo',
            'price' => 890,
            'stock' => 2,
        ]);
        $foodThermos = Product::create([
            'category_id' => $food->id,
            'name' => 'Термос для їжі Zojirushi 0.5 л',
            'slug' => 'zojirushi-food-word',
            'brand' => 'Zojirushi',
            'price' => 2100,
            'stock' => 2,
        ]);

        Product::create([
            'category_id' => $accessories->id,
            'name' => 'Термос Stanley Adventure 1L',
            'slug' => 'brand-named-termos-word',
            'brand' => 'Термос',
            'price' => 400,
            'stock' => 1,
        ]);

        $results = app(SmartSearch::class)->search('термос', 8, 5);
        $productIds = $results['products']->pluck('id');

        $this->assertNull($results['brand']);
        $this->assertTrue($productIds->contains($thermos->id));
        $this->assertTrue($productIds->contains($mug->id));
        $this->assertTrue($productIds->contains($foodThermos->id));
        $this->assertLessThan(
            8,
            $results['products']->where('category_id', $accessories->id)->count(),
        );
    }

    public function test_specific_query_keeps_relevance_order_without_forcing_other_categories(): void
    {
        $thermoses = Category::create(['name' => 'Термоси', 'slug' => 'termosy-specific']);
        $accessories = Category::create(['name' => 'Аксесуари для термосів', 'slug' => 'aksessuary-specific']);

        Product::create([
            'category_id' => $accessories->id,
            'name' => 'Кришка для термоса Zojirushi SM-WA Pink',
            'slug' => 'zojirushi-lid-specific',
            'brand' => 'Zojirushi',
            'price' => 250,
            'stock' => 4,
        ]);
        $thermos = Product::create([
            'category_id' => $thermoses->id,
            'name' => 'Термос Zojirushi SV-GR50EAA 0.5 л Blue',
            'slug' => 'zojirushi-thermos-specific',
            'brand' => 'Zojirushi',
            'price' => 1930,
            'stock' => 3,
        ]);

        $results = app(SmartSearch::class)->search('zojirushi термос', 8, 5);

        $this->assertTrue($results['products']->contains('id', $thermos->id));
        $this->assertSame($thermos->id, $results['products']->first()?->id);
        $this->assertTrue($results['categories']->contains('name', 'Термоси'));
    }
}
