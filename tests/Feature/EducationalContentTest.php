<?php

namespace Tests\Feature;

use App\Content\EducationalContentPublisher;
use App\Content\ListingImageGuard;
use App\Models\Blog;
use App\Models\EducationalGuide;
use App\Models\ProductCategory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EducationalContentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_blog_index_redirects_and_new_pages_return_200_with_meta(): void
    {
        $this->get('/blog')->assertRedirect('/blogs');

        $evidence = $this->get('/blog/bpc-157-vs-tb-500-evidence');
        $evidence->assertOk();
        $evidence->assertSee('BPC-157 vs TB-500: What the Evidence Shows', false);
        $evidence->assertSee('What the Evidence Actually Shows', false);
        $evidence->assertSee('https://peptidemap.com/blog/bpc-157-vs-tb-500-evidence', false);
        $evidence->assertSee('https://peptidemap.com/blogs', false);
        $evidence->assertSee('property="og:type" content="article"', false);
        $evidence->assertSee('Are BPC-157 and TB-500 the same peptide?', false);
        $evidence->assertSee('/testing-labs', false);
        // Inertia JSON escapes slashes, so the body link is \/compare\/...
        $evidence->assertSee('compare\\/bpc-157-vs-tb-500', false);
        $evidence->assertSee('mdpi.com\\/2076-3417\\/16\\/12\\/6202', false);
        $evidence->assertDontSee('Note for Meta Optimizer', false);
        $evidence->assertDontSee('suggested_slug', false);
        $evidence->assertDontSee('thin placeholder', false);
        $evidence->assertDontSee('peptidemethods.com', false);
        $evidence->assertDontSee('kinetixatx.com', false);
        $evidence->assertDontSee('https://peptidemap.com/blog"', false);

        $this->get('/guides')->assertOk()->assertSee('Research Peptide Guides', false);
        $this->get('/guides/beginners-guide-to-research-peptides')->assertOk()
            ->assertSee('Beginner’s Guide to Research Peptides', false)
            ->assertSee('blog\\/how-to-verify-a-peptide-vendor-certificate-of-analysis', false)
            ->assertSee('/testing-labs', false)
            ->assertSee('https://peptidemap.com/guides', false)
            ->assertDontSee('peptides.so', false)
            ->assertDontSee('Note for Meta Optimizer', false);

        $legality = $this->get('/guides/peptide-legality-fda-ruo-compounding');
        $legality->assertOk();
        $legality->assertSee('Are Research Peptides Legal? FDA &amp; RUO Basics', false);
        $legality->assertSee('Last verified against FDA and HHS primary sources: 2026-11-30', false);
        $legality->assertSee('https://peptidemap.com/guides/peptide-legality-fda-ruo-compounding', false);
        $legality->assertDontSee('formblends', false);
        $legality->assertDontSee('FormBlends', false);
        $legality->assertDontSee('Note for Meta Optimizer', false);

        $sitemap = $this->get('/sitemap.xml')->assertOk();
        $sitemap->assertSee('https://peptidemap.com/guides/beginners-guide-to-research-peptides', false);
        $sitemap->assertSee('https://peptidemap.com/blog/bpc-157-vs-tb-500-evidence', false);
        $sitemap->assertSee('https://peptidemap.com/guides', false);
        foreach ([
            'glow-vs-klow',
            'orforglipron-vs-tirzepatide',
            'retatrutide-vs-tirzepatide',
            'retatrutide-cagrilintide-blend',
            'cagrilintide-vs-eloralintide',
            'eloralintide-tirzepatide-vs-retatrutide',
        ] as $slug) {
            $sitemap->assertSee('https://peptidemap.com/blog/'.$slug, false);
        }
    }

    public function test_six_evidence_notes_are_published_once_with_same_origin_covers(): void
    {
        $slugs = [
            'glow-vs-klow',
            'orforglipron-vs-tirzepatide',
            'retatrutide-vs-tirzepatide',
            'retatrutide-cagrilintide-blend',
            'cagrilintide-vs-eloralintide',
            'eloralintide-tirzepatide-vs-retatrutide',
        ];

        $ids = [];
        foreach ($slugs as $slug) {
            $blog = Blog::where('slug', $slug)->firstOrFail();
            $this->assertSame(1, Blog::where('slug', $slug)->count());
            $this->assertSame('/images/educational/'.$slug.'.png', $blog->image);
            $this->assertSame('https://peptidemap.com/images/educational/'.$slug.'.png', $blog->seo_og_image);
            $this->assertSame('2026-10-05', $blog->published_at->toDateString());
            $this->assertFalse((bool) $blog->is_featured);
            $this->assertSame('Research', $blog->blog_type);
            $this->assertSame('published', $blog->status);
            $this->assertStringNotContainsString('/workspace/', (string) $blog->content);
            $this->assertStringNotContainsString('/workspace/', (string) $blog->image);
            $this->assertStringNotContainsString('CMS paste', (string) $blog->content);
            $this->assertStringNotContainsString('67724-34-9', (string) $blog->content);
            $this->assertStringNotContainsString('picsum.photos', (string) $blog->image);
            $this->assertStringNotContainsString('unsplash.com', (string) $blog->image);
            $this->assertFileExists(public_path('images/educational/'.$slug.'.png'));
            $this->assertFileExists(resource_path('content/educational/'.$slug.'.md'));
            $ids[$slug] = $blog->id;
        }

        $before = Blog::count();
        EducationalContentPublisher::sync();

        $this->assertSame($before, Blog::count());
        foreach ($slugs as $slug) {
            $blog = Blog::where('slug', $slug)->firstOrFail();
            $this->assertSame($ids[$slug], $blog->id);
            $this->assertSame('/images/educational/'.$slug.'.png', $blog->image);
            $this->assertSame('2026-10-05', $blog->published_at->toDateString());
            $this->assertFalse((bool) $blog->is_featured);
        }

        $glow = $this->get('/blog/glow-vs-klow');
        $glow->assertOk();
        $glow->assertSee('GLOW vs KLOW: What the Blend Labels Contain', false);
        $glow->assertSee('67727-97-3', false);
        $glow->assertSee('/images/educational/glow-vs-klow.png', false);
        $glow->assertDontSee('67724-34-9', false);
        $glow->assertDontSee('/workspace/', false);
        $glow->assertDontSee('CMS paste', false);
        $glow->assertDontSee('picsum.photos', false);
        $glow->assertDontSee('unsplash.com', false);

        $orforBlog = Blog::where('slug', 'orforglipron-vs-tirzepatide')->firstOrFail();
        $this->assertStringContainsString('/encyclopedia/orforglipron', $orforBlog->content);
        $this->assertStringContainsString('/encyclopedia/tirzepatide', $orforBlog->content);
        $this->assertStringNotContainsString('/encyclopedia/Orforglipron', $orforBlog->content);
        $this->assertStringNotContainsString('/encyclopedia/Tirzepatide', $orforBlog->content);
        $this->assertStringNotContainsString('returned HTTP 200', $orforBlog->content);
        $this->assertStringContainsString('−11.2%', $orforBlog->content);
        $this->assertStringContainsString('−12.4%', $orforBlog->content);
        $this->assertStringContainsString('−20.9%', $orforBlog->content);
        $this->assertStringContainsString('−22.5%', $orforBlog->content);
        $this->assertStringContainsString('Foundayo', $orforBlog->content);
        $orfor = $this->get('/blog/orforglipron-vs-tirzepatide');
        $orfor->assertOk();
        $orfor->assertSee('Foundayo', false);
        $orfor->assertSee('\u221211.2%', false);
        $orfor->assertSee('\u221212.4%', false);
        $orfor->assertSee('\u221220.9%', false);
        $orfor->assertSee('\u221222.5%', false);
        $orfor->assertDontSee('/workspace/', false);

        $retaBlog = Blog::where('slug', 'retatrutide-vs-tirzepatide')->firstOrFail();
        $this->assertStringContainsString('/encyclopedia/retatrutide', $retaBlog->content);
        $this->assertStringContainsString('/encyclopedia/tirzepatide', $retaBlog->content);
        $this->assertStringNotContainsString('/encyclopedia/Retatrutide', $retaBlog->content);
        $this->assertStringNotContainsString('/encyclopedia/Tirzepatide', $retaBlog->content);
        $this->assertStringContainsString('−25.0%', $retaBlog->content);
        $this->assertStringContainsString('−28.3%', $retaBlog->content);
        $this->assertStringContainsString('−18.8%', $retaBlog->content);
        $this->assertStringNotContainsString('still says', $retaBlog->content);
        $reta = $this->get('/blog/retatrutide-vs-tirzepatide');
        $reta->assertOk();
        $reta->assertSee('\u221225.0%', false);
        $reta->assertSee('\u221228.3%', false);
        $reta->assertSee('\u221218.8%', false);
        $reta->assertSee('TRIUMPH-5', false);
        $reta->assertDontSee('/workspace/', false);

        $blendBlog = Blog::where('slug', 'retatrutide-cagrilintide-blend')->firstOrFail();
        $this->assertStringContainsString('/encyclopedia/retatrutide', $blendBlog->content);
        $this->assertStringContainsString('/encyclopedia/Cagrilintide', $blendBlog->content);
        $this->assertStringNotContainsString('/encyclopedia/Retatrutide', $blendBlog->content);
        $this->assertStringNotContainsString('/encyclopedia/cagrilintide', $blendBlog->content);
        $this->assertStringContainsString('−20.4%', $blendBlog->content);
        $this->assertStringContainsString('−22.7%', $blendBlog->content);
        $blend = $this->get('/blog/retatrutide-cagrilintide-blend');
        $blend->assertOk();
        $blend->assertSee('\u221220.4%', false);
        $blend->assertSee('\u221222.7%', false);
        $blend->assertSee('not a published clinical trial', false);
        $blend->assertDontSee('/workspace/', false);

        $amylinBlog = Blog::where('slug', 'cagrilintide-vs-eloralintide')->firstOrFail();
        $this->assertStringContainsString('−11.5%', $amylinBlog->content);
        $this->assertStringContainsString('−23.3%', $amylinBlog->content);
        $this->assertStringContainsString('−20.1%', $amylinBlog->content);
        $amylin = $this->get('/blog/cagrilintide-vs-eloralintide');
        $amylin->assertOk();
        $amylin->assertSee('\u221211.5%', false);
        $amylin->assertSee('\u221223.3%', false);
        $amylin->assertSee('\u221220.1%', false);
        $amylin->assertDontSee('/workspace/', false);

        $comboBlog = Blog::where('slug', 'eloralintide-tirzepatide-vs-retatrutide')->firstOrFail();
        $this->assertStringContainsString('−23.3%', $comboBlog->content);
        $this->assertStringContainsString('−25.0%', $comboBlog->content);
        $this->assertStringContainsString('−28.3%', $comboBlog->content);
        $this->assertStringContainsString('−18.8%', $comboBlog->content);
        $this->assertStringContainsString('−20.8%', $comboBlog->content);
        $combo = $this->get('/blog/eloralintide-tirzepatide-vs-retatrutide');
        $combo->assertOk();
        $combo->assertSee('\u221223.3%', false);
        $combo->assertSee('\u221225.0%', false);
        $combo->assertSee('\u221228.3%', false);
        $combo->assertSee('\u221218.8%', false);
        $combo->assertSee('\u221220.8%', false);
        $combo->assertSee('images\\/educational\\/eloralintide-tirzepatide-vs-retatrutide.png', false);
        $combo->assertDontSee('/workspace/', false);
        $combo->assertDontSee('CMS paste', false);
        $combo->assertDontSee('67724-34-9', false);
    }

    public function test_fda_correction_preserves_an_existing_byline(): void
    {
        Blog::where('slug', 'fda-peptide-reclassification-2026-what-researchers-need-to-know')
            ->update([
                'author_name' => 'Dr. Sarah Chen',
                'author_job' => 'Regulatory Affairs Editor',
                'is_featured' => true,
                'image' => 'https://images.unsplash.com/photo-1582719478250-c89cae4dc85b',
            ]);

        EducationalContentPublisher::sync();

        $blog = Blog::where('slug', 'fda-peptide-reclassification-2026-what-researchers-need-to-know')->first();
        $this->assertSame('Dr. Sarah Chen', $blog->author_name);
        $this->assertSame('Regulatory Affairs Editor', $blog->author_job);
        $this->assertTrue((bool) $blog->is_featured);
        $this->assertSame('/images/educational/fda-peptide-reclassification-2026.png', $blog->image);
        $this->assertSame(
            'https://peptidemap.com/images/educational/fda-peptide-reclassification-2026.png',
            $blog->seo_og_image
        );
        $this->assertSame('2026-04-04', $blog->published_at->toDateString());
        $this->assertStringNotContainsString('back to Category 1', (string) $blog->content);
        $this->assertNull($blog->introduction);
        $this->assertNull($blog->detailed_analysis);
    }

    public function test_fda_reclassification_post_does_not_conflate_category_2_with_permission(): void
    {
        $response = $this->get('/blog/fda-peptide-reclassification-2026-what-researchers-need-to-know');
        $response->assertOk();
        $response->assertSee('FDA 2026: Category 2 Removal Is Not Permission', false);
        $response->assertSee('https://peptidemap.com/blogs', false);
        $response->assertSee('advisory', false);
        $response->assertDontSee('back to Category 1', false);
        $response->assertDontSee('can now produce', false);
        $response->assertDontSee('restored to Category 1', false);
        $response->assertDontSee('reopening compounding', false);
        $response->assertDontSee('PeptideMaps', false);
    }

    public function test_listing_cards_use_article_covers_and_indexes_are_chronological(): void
    {
        $evidencePath = '/images/educational/bpc-157-vs-tb-500-evidence.png';
        $evidence = Blog::where('slug', 'bpc-157-vs-tb-500-evidence')->firstOrFail();
        $this->assertSame($evidencePath, $evidence->image);
        $this->assertSame('https://peptidemap.com'.$evidencePath, $evidence->seo_og_image);
        $this->assertStringNotContainsString('og-default', $evidence->image);
        $this->assertStringNotContainsString('1.jpg', $evidence->image);
        $this->assertFileExists(public_path(ltrim($evidencePath, '/')));
        $this->assertFileExists(resource_path('content/educational/images/bpc-157-vs-tb-500-evidence.png'));

        $fda = Blog::where('slug', 'fda-peptide-reclassification-2026-what-researchers-need-to-know')->firstOrFail();
        $this->assertSame('/images/educational/fda-peptide-reclassification-2026.png', $fda->image);
        $this->assertStringNotContainsString('og-default', (string) $fda->image);
        $this->assertStringNotContainsString('1.jpg', (string) $fda->image);

        $beginner = EducationalGuide::where('slug', 'beginners-guide-to-research-peptides')->firstOrFail();
        $legality = EducationalGuide::where('slug', 'peptide-legality-fda-ruo-compounding')->firstOrFail();
        $this->assertSame('/images/educational/beginners-guide-to-research-peptides.png', $beginner->cover);
        $this->assertSame('/images/educational/peptide-legality-fda-ruo-compounding.png', $legality->cover);
        $this->assertNotSame($beginner->cover, $legality->cover);
        $this->assertSame('https://peptidemap.com'.$beginner->cover, $beginner->seo_og_image);
        $this->assertSame('https://peptidemap.com'.$legality->cover, $legality->seo_og_image);
        $this->assertFileExists(public_path(ltrim($beginner->cover, '/')));
        $this->assertFileExists(public_path(ltrim($legality->cover, '/')));

        $newestSlug = 'eloratzp-eloralintide-plus-tirzepatide-what-is-published';
        $newestImage = '/images/educational/'.$newestSlug.'.png';

        $this->get('/blogs')->assertOk()->assertInertia(fn ($page) => $page
            ->component('Frontend/BlogListing')
            ->missing('featured')
            ->where('blogs.data.0.slug', $newestSlug)
            ->where('blogs.data.0.image', $newestImage)
            ->where('blogs.data.1.slug', 'hhs-503a-peptide-enforcement-discretion-2026')
            ->where('blogs.data.1.image', '/images/educational/hhs-503a-peptide-enforcement-discretion-2026.png')
            ->where('blogs.data.2.slug', 'orforglipron-vs-oral-semaglutide-compare')
            ->where('blogs.data.2.image', '/images/educational/orforglipron-vs-oral-semaglutide-compare.png')
            ->where('blogs.data.3.slug', 'eloralintide-vs-petrelintide')
            ->where('blogs.data.3.image', '/images/educational/eloralintide-vs-petrelintide.png')
            ->where('blogs.data.4.slug', 'selank-vs-semax')
            ->where('blogs.data.4.image', '/images/educational/selank-vs-semax.png')
            ->where('blogs.data.5.slug', 'retatrutide-vs-semaglutide')
            ->where('blogs.data.5.image', '/images/educational/retatrutide-vs-semaglutide.png')
            ->where('blogs.data.6.slug', 'ipamorelin-vs-sermorelin')
            ->where('blogs.data.6.image', '/images/educational/ipamorelin-vs-sermorelin.png')
            ->where('blogs.data.7.slug', 'mots-c-vs-nad')
            ->where('blogs.data.7.image', '/images/educational/mots-c-vs-nad.png')
            ->where('blogs.data.8.slug', 'retatrutide-side-effects-trial-data')
            ->where('blogs.data.8.image', '/images/educational/retatrutide-side-effects-trial-data.png')
            ->where('blogs.data.9.slug', 'compounded-glp-1-status')
            ->where('blogs.data.9.image', '/images/educational/compounded-glp-1-status.png')
            ->where('blogs.data.10.slug', 'orforglipron-vs-oral-semaglutide')
            ->where('blogs.data.10.image', '/images/educational/orforglipron-vs-oral-semaglutide.png')
            ->where('blogs.data.11.slug', 'cagrisema-vs-tirzepatide')
            ->where('blogs.data.11.image', '/images/educational/cagrisema-vs-tirzepatide.png')
            ->where('blogs.data.12.slug', 'aod-9604-vs-tesamorelin')
            ->where('blogs.data.12.image', '/images/educational/aod-9604-vs-tesamorelin.png')
            ->where('blogs.data.13.slug', 'bpc-157-vs-ghk-cu')
            ->where('blogs.data.13.image', '/images/educational/bpc-157-vs-ghk-cu.png')
            ->where('blogs.data.14.slug', 'retatrutide-testing-coa-limits')
            ->where('blogs.data.14.image', '/images/educational/retatrutide-testing-coa-limits.png')
            ->where('blogs.data.15.slug', 'cjc-1295-dac-vs-no-dac')
            ->where('blogs.data.16.slug', 'eloralintide-tirzepatide-vs-retatrutide')
        );

        $this->get('/blogs?page=2')->assertOk()->assertInertia(fn ($page) => $page
            ->where('blogs.data.0.slug', 'orforglipron-vs-tirzepatide')
            ->where('blogs.data.0.image', '/images/educational/orforglipron-vs-tirzepatide.png')
            ->where('blogs.data.1.slug', 'glow-vs-klow')
            ->where('blogs.data.1.image', '/images/educational/glow-vs-klow.png')
            ->where('blogs.data.2.slug', 'tesamorelin-vs-sermorelin')
            ->where('blogs.data.2.image', '/images/educational/tesamorelin-vs-sermorelin.png')
            ->where('blogs.data.3.slug', 'bpc-157-vs-tb-500-evidence')
            ->where('blogs.data.3.image', $evidencePath)
            ->where('blogs.data.4.slug', 'how-to-verify-a-peptide-vendor-certificate-of-analysis')
            ->where('blogs.data.4.image', '/images/educational/how-to-verify-a-peptide-vendor-certificate-of-analysis.png')
        );

        $this->get('/news')->assertOk()->assertInertia(fn ($page) => $page
            ->component('Frontend/KnowledgeCenter')
            ->missing('featuredBlogs')
            ->where('latestBlogs.0.slug', $newestSlug)
            ->where('latestBlogs.0.image', $newestImage)
            ->where('latestBlogs.1.slug', 'hhs-503a-peptide-enforcement-discretion-2026')
            ->where('latestBlogs.2.slug', 'orforglipron-vs-oral-semaglutide-compare')
            ->where('latestBlogs.3.slug', 'eloralintide-vs-petrelintide')
            ->where('latestBlogs.4.slug', 'selank-vs-semax')
            ->where('latestBlogs.5.slug', 'retatrutide-vs-semaglutide')
            ->where('latestBlogs.6.slug', 'ipamorelin-vs-sermorelin')
            ->where('latestBlogs.7.slug', 'mots-c-vs-nad')
            ->where('latestBlogs.8.slug', 'retatrutide-side-effects-trial-data')
            ->where('latestBlogs.9.slug', 'compounded-glp-1-status')
            ->where('latestBlogs.10.slug', 'orforglipron-vs-oral-semaglutide')
            ->where('latestBlogs.11.slug', 'cagrisema-vs-tirzepatide')
            ->where('latestBlogs.12.slug', 'aod-9604-vs-tesamorelin')
            ->where('latestBlogs.13.slug', 'bpc-157-vs-ghk-cu')
            ->where('latestBlogs.14.slug', 'retatrutide-testing-coa-limits')
            ->where('latestBlogs.15.slug', 'cjc-1295-dac-vs-no-dac')
            ->where('latestBlogs.16.slug', 'eloralintide-tirzepatide-vs-retatrutide')
            ->where('latestBlogs.22.slug', 'tesamorelin-vs-sermorelin')
            ->where('latestBlogs.23.slug', 'bpc-157-vs-tb-500-evidence')
            ->where('latestBlogs.24.slug', 'how-to-verify-a-peptide-vendor-certificate-of-analysis')
            ->where('latestBlogs.25.slug', 'fda-peptide-reclassification-2026-what-researchers-need-to-know')
        );

        $this->get('/guides')->assertOk()->assertInertia(fn ($page) => $page
            ->component('Frontend/GuideListing')
            ->where('guides.0.slug', 'compounded-vs-ruo-peptides')
            ->where('guides.0.cover', '/images/educational/compounded-vs-ruo-peptides.png')
            ->where('guides.1.slug', 'bacteriostatic-water-literacy')
            ->where('guides.2.slug', 'peptide-legality-fda-ruo-compounding')
            ->where('guides.3.slug', 'beginners-guide-to-research-peptides')
            ->where('guides', function ($guides) {
                $covers = collect($guides)->pluck('cover')->sort()->values()->all();

                return $covers === [
                    '/images/educational/bacteriostatic-water-literacy.png',
                    '/images/educational/beginners-guide-to-research-peptides.png',
                    '/images/educational/compounded-vs-ruo-peptides.png',
                    '/images/educational/peptide-legality-fda-ruo-compounding.png',
                ];
            })
        );
    }

    public function test_listing_image_guard_rejects_empty_and_generic_placeholders(): void
    {
        $rejected = [
            ['blog', 'bpc-157-vs-tb-500-evidence', null],
            ['blog', 'bpc-157-vs-tb-500-evidence', ''],
            ['blog', 'bpc-157-vs-tb-500-evidence', '1.jpg'],
            ['blog', 'bpc-157-vs-tb-500-evidence', '/images/blogs/1.jpg'],
            ['blog', 'bpc-157-vs-tb-500-evidence', 'https://peptidemap.com/images/og-default-v8.png'],
            ['blog', 'bpc-157-vs-tb-500-evidence', 'https://images.unsplash.com/photo-1'],
            ['blog', 'bpc-157-vs-tb-500-evidence', 'https://picsum.photos/seed/x/800/500'],
            ['guide', 'beginners-guide-to-research-peptides', null],
            ['guide', 'peptide-legality-fda-ruo-compounding', '/images/og-default-v8.png'],
        ];

        foreach ($rejected as [$kind, $slug, $image]) {
            try {
                ListingImageGuard::assertArticleSpecific($kind, $slug, $image);
                $this->fail('Expected guard to reject '.$kind.' '.$slug.' image '.var_export($image, true));
            } catch (\RuntimeException $e) {
                $this->assertNotSame('', $e->getMessage());
            }
        }

        ListingImageGuard::assertPresent('blog', 'legacy-demo', '1.jpg');
        ListingImageGuard::assertArticleSpecific(
            'blog',
            'bpc-157-vs-tb-500-evidence',
            '/images/educational/bpc-157-vs-tb-500-evidence.png'
        );
    }

    public function test_compare_pair_links_to_the_evidence_article(): void
    {
        ProductCategory::create(['name' => 'BPC-157', 'slug' => 'bpc-157', 'is_active' => true]);
        ProductCategory::create(['name' => 'TB-500', 'slug' => 'tb-500', 'is_active' => true]);

        $this->get('/compare/bpc-157-vs-tb-500')
            ->assertOk()
            ->assertSee('blog\\/bpc-157-vs-tb-500-evidence', false);
    }

    public function test_four_content_qa_pieces_publish_once_with_required_phrases(): void
    {
        $tesamorelin = Blog::where('slug', 'tesamorelin-vs-sermorelin')->firstOrFail();
        $bac = EducationalGuide::where('slug', 'bacteriostatic-water-literacy')->firstOrFail();
        $bpc = Blog::where('slug', 'bpc-157-vs-tb-500-evidence')->firstOrFail();
        $legality = EducationalGuide::where('slug', 'peptide-legality-fda-ruo-compounding')->firstOrFail();

        $this->assertSame(1, Blog::where('slug', 'tesamorelin-vs-sermorelin')->count());
        $this->assertSame(1, EducationalGuide::where('slug', 'bacteriostatic-water-literacy')->count());
        $this->assertSame(1, Blog::where('slug', 'bpc-157-vs-tb-500-evidence')->count());
        $this->assertSame(1, EducationalGuide::where('slug', 'peptide-legality-fda-ruo-compounding')->count());

        $this->assertSame('/images/educational/tesamorelin-vs-sermorelin.png', $tesamorelin->image);
        $this->assertSame('https://peptidemap.com/images/educational/tesamorelin-vs-sermorelin.png', $tesamorelin->seo_og_image);
        $this->assertSame('2026-09-30', $tesamorelin->published_at->toDateString());
        $this->assertSame('published', $tesamorelin->status);
        $this->assertFileExists(public_path('images/educational/tesamorelin-vs-sermorelin.png'));
        $this->assertStringContainsString('EGRIFTA', $tesamorelin->content);
        $this->assertStringContainsString('GEREF', $tesamorelin->content);
        $this->assertStringContainsString('June 18, 2009', $tesamorelin->content);
        $this->assertStringContainsString('Not indicated for weight-loss management', $tesamorelin->content);
        $this->assertStringContainsString('hexenoyl', $tesamorelin->content);
        $this->assertStringNotContainsString('Note for Meta Optimizer', $tesamorelin->content);
        $this->assertStringNotContainsString('suggested_slug', $tesamorelin->content);
        $this->assertStringNotContainsString('/workspace/', $tesamorelin->content);

        $this->assertSame('/images/educational/bacteriostatic-water-literacy.png', $bac->cover);
        $this->assertSame('https://peptidemap.com'.$bac->cover, $bac->seo_og_image);
        $this->assertSame('2026-09-30', $bac->published_at->toDateString());
        $this->assertSame('published', $bac->status);
        $this->assertSame('Literacy', $bac->guide_type);
        $this->assertFileExists(public_path('images/educational/bacteriostatic-water-literacy.png'));
        $this->assertStringContainsString('benzyl alcohol', $bac->content);
        $this->assertStringContainsString('not an active peptide', $bac->content);
        $this->assertStringContainsString('neonates', $bac->content);
        $this->assertStringContainsString('not instructions for reconstituting research chemicals', $bac->description);
        $this->assertStringContainsString('without reconstitution recipes', $bac->content);
        $this->assertStringNotContainsString('Note for Meta Optimizer', $bac->content);
        $this->assertStringNotContainsString('/workspace/', $bac->content);

        $this->assertSame('/images/educational/bpc-157-vs-tb-500-evidence.png', $bpc->image);
        $this->assertSame('2026-09-29', $bpc->published_at->toDateString());
        $this->assertStringContainsString('Ac-LKKTETQ', $bpc->content);
        $this->assertStringContainsString('are not the same substance', $bpc->content);
        $this->assertStringContainsString('did not confer additional benefits', $bpc->content);
        $this->assertStringContainsString('Biçer', $bpc->content);
        $this->assertStringContainsString('not</strong> confirmed', $bpc->content);
        $this->assertStringContainsString('full-length thymosin', $bpc->content);
        $this->assertStringContainsString('https://www.jointdrs.org/full-text/1851', $bpc->content);
        $this->assertStringContainsString('https://www.fda.gov/media/193349/download', $bpc->content);
        $this->assertStringNotContainsString('thin placeholder', $bpc->content);
        $this->assertStringNotContainsString('Note for Meta Optimizer', $bpc->content);

        $this->assertStringContainsString('has not yet announced if it will accept or reject', $legality->content);
        $this->assertStringContainsString('before the end of February 2027', $legality->content);
        $this->assertStringContainsString('dihexa acetate', $legality->content);
        $this->assertStringContainsString('PEG-MGF', $legality->content);
        $this->assertStringContainsString('non-pegylated MGF', $legality->content);
        $this->assertStringNotContainsString('Peptide Partners', $legality->content);
        $this->assertStringContainsString('an online peptide seller', $legality->content);
        $this->assertStringContainsString('for research use only', $legality->content);
        $this->assertStringContainsString('not permission to compound', $legality->content);
        $this->assertStringContainsString('Last verified against FDA and HHS primary sources: 2026-11-30', $legality->content);
        $this->assertStringContainsString('not, by itself, a license to compound', $legality->content);
        $this->assertStringNotContainsString('formblends', strtolower($legality->content));
        $this->assertStringNotContainsString('Note for Meta Optimizer', $legality->content);

        $ids = [
            'tesamorelin' => $tesamorelin->id,
            'bac' => $bac->id,
            'bpc' => $bpc->id,
            'legality' => $legality->id,
        ];
        $blogCount = Blog::count();
        $guideCount = EducationalGuide::count();

        EducationalContentPublisher::sync();

        $this->assertSame($blogCount, Blog::count());
        $this->assertSame($guideCount, EducationalGuide::count());
        $this->assertSame($ids['tesamorelin'], Blog::where('slug', 'tesamorelin-vs-sermorelin')->firstOrFail()->id);
        $this->assertSame($ids['bac'], EducationalGuide::where('slug', 'bacteriostatic-water-literacy')->firstOrFail()->id);
        $this->assertSame($ids['bpc'], Blog::where('slug', 'bpc-157-vs-tb-500-evidence')->firstOrFail()->id);
        $this->assertSame($ids['legality'], EducationalGuide::where('slug', 'peptide-legality-fda-ruo-compounding')->firstOrFail()->id);
        $this->assertSame(1, Blog::where('slug', 'tesamorelin-vs-sermorelin')->count());
        $this->assertSame(1, EducationalGuide::where('slug', 'bacteriostatic-water-literacy')->count());

        $ghrh = $this->get('/blog/tesamorelin-vs-sermorelin');
        $ghrh->assertOk();
        $ghrh->assertSee('Tesamorelin vs Sermorelin: GHRH Analog Differences', false);
        $ghrh->assertSee('How These GHRH Analogs Differ', false);
        $ghrh->assertSee('https://peptidemap.com/blog/tesamorelin-vs-sermorelin', false);
        $ghrh->assertSee('EGRIFTA', false);
        $ghrh->assertSee('June 18, 2009', false);
        $ghrh->assertSee('Not indicated for weight-loss management', false);
        $ghrh->assertSee('/images/educational/tesamorelin-vs-sermorelin.png', false);
        $ghrh->assertDontSee('Note for Meta Optimizer', false);
        $ghrh->assertDontSee('suggested_slug', false);
        $ghrh->assertDontSee('/workspace/', false);

        $water = $this->get('/guides/bacteriostatic-water-literacy');
        $water->assertOk();
        $water->assertSee('Bacteriostatic Water Literacy Guide', false);
        $water->assertSee('https://peptidemap.com/guides/bacteriostatic-water-literacy', false);
        $water->assertSee('benzyl alcohol', false);
        $water->assertSee('not an active peptide', false);
        $water->assertSee('neonates', false);
        $water->assertSee('/images/educational/bacteriostatic-water-literacy.png', false);
        $water->assertDontSee('Note for Meta Optimizer', false);
        $water->assertDontSee('/workspace/', false);

        $evidence = $this->get('/blog/bpc-157-vs-tb-500-evidence');
        $evidence->assertOk();
        $evidence->assertSee('Ac-LKKTETQ', false);
        $evidence->assertSee('are not the same substance', false);
        $evidence->assertSee('did not confer additional benefits', false);
        $evidence->assertSee('jointdrs.org\\/full-text\\/1851', false);
        $evidence->assertSee('fda.gov\\/media\\/193349\\/download', false);
        $evidence->assertDontSee('thin placeholder', false);

        $pathway = $this->get('/guides/peptide-legality-fda-ruo-compounding');
        $pathway->assertOk();
        $pathway->assertSee('has not yet announced if it will accept or reject', false);
        $pathway->assertSee('before the end of February 2027', false);
        $pathway->assertSee('dihexa acetate', false);
        $pathway->assertSee('PEG-MGF', false);
        $pathway->assertDontSee('Peptide Partners', false);
        $pathway->assertSee('for research use only', false);
        $pathway->assertSee('not permission to compound', false);
        $pathway->assertDontSee('formblends', false);

        $this->get('/sitemap.xml')->assertOk()
            ->assertSee('https://peptidemap.com/blog/tesamorelin-vs-sermorelin', false)
            ->assertSee('https://peptidemap.com/guides/bacteriostatic-water-literacy', false);
    }

    public function test_coa_cjc_and_retatrutide_testing_notes_publish_once_with_covers(): void
    {
        $slugs = [
            'how-to-verify-a-peptide-vendor-certificate-of-analysis',
            'cjc-1295-dac-vs-no-dac',
            'retatrutide-testing-coa-limits',
        ];

        foreach ($slugs as $slug) {
            $this->assertSame(1, Blog::where('slug', $slug)->count());
            $blog = Blog::where('slug', $slug)->firstOrFail();
            $this->assertSame('/images/educational/'.$slug.'.png', $blog->image);
            $this->assertSame('https://peptidemap.com/images/educational/'.$slug.'.png', $blog->seo_og_image);
            $this->assertSame('published', $blog->status);
            $this->assertNull($blog->introduction);
            $this->assertNull($blog->detailed_analysis);
            $this->assertNull($blog->conclusion);
            $this->assertFileExists(public_path('images/educational/'.$slug.'.png'));
            $this->assertFileExists(resource_path('content/educational/'.$slug.'.md'));
            $this->assertFileExists(resource_path('content/educational/images/'.$slug.'.png'));
            $this->assertStringNotContainsString('/workspace/', (string) $blog->content);
            $this->assertStringNotContainsString('/workspace/', (string) $blog->image);
            $this->assertStringNotContainsString('/workspace/', (string) $blog->description);
            $this->assertStringNotContainsString('/workspace/', (string) $blog->seo_og_image);
            $this->assertStringNotContainsString('CMS paste', (string) $blog->content);
            $this->assertStringNotContainsString('CHANGES', (string) $blog->content);
            $this->assertStringNotContainsString('Note for Meta Optimizer', (string) $blog->content);
            $this->assertStringNotContainsString('PeptideMaps', (string) $blog->content);
            $lowerContent = strtolower((string) $blog->content);
            $this->assertStringNotContainsString('forthcoming', $lowerContent);
            $this->assertStringNotContainsString('when shipped', $lowerContent);
            $this->assertStringNotContainsString('deepen', $lowerContent);
            $this->assertStringNotContainsString('todo', $lowerContent);
            $this->assertStringNotContainsString('picsum.photos', (string) $blog->image);
            $this->assertStringNotContainsString('unsplash.com', (string) $blog->image);
        }

        $coa = Blog::where('slug', 'how-to-verify-a-peptide-vendor-certificate-of-analysis')->firstOrFail();
        $this->assertSame('2026-04-06', $coa->published_at->toDateString());
        $this->assertSame('Guides', $coa->blog_type);
        $this->assertStringContainsString('shared COA', $coa->content);
        $this->assertStringContainsString('janoshik.com/verify', $coa->content);
        $this->assertStringContainsString('does not endorse Janoshik', $coa->content);
        $this->assertStringContainsString('/blog/retatrutide-testing-coa-limits', $coa->content);
        $this->assertStringContainsString('/testing-labs', $coa->content);
        $this->assertStringNotContainsString('minimum research grade', $coa->content);
        $this->assertStringNotContainsString('96%', $coa->content);
        $joinedPoints = implode(' ', $coa->key_points ?? []);
        $this->assertStringNotContainsString('96%', $joinedPoints);
        $this->assertStringNotContainsString('PeptideMaps', $joinedPoints);

        $cjc = Blog::where('slug', 'cjc-1295-dac-vs-no-dac')->firstOrFail();
        $this->assertSame('2026-10-07', $cjc->published_at->toDateString());
        $this->assertSame('Research', $cjc->blog_type);
        $this->assertFalse((bool) $cjc->is_featured);
        $this->assertStringContainsString('Modified GRF 1-29', $cjc->content);
        $this->assertStringContainsString('5.8–8.1 days', $cjc->content);
        $this->assertStringContainsString('16352683', $cjc->content);
        $this->assertStringContainsString('446262-90-4', $cjc->content);
        $this->assertStringContainsString('863288-34-0', $cjc->content);
        $this->assertStringContainsString('3647.2', $cjc->content);
        $this->assertStringContainsString('3367.9', $cjc->content);
        $this->assertStringContainsString('C165H269N47O46', $cjc->content);
        $this->assertStringContainsString('does not transfer', $cjc->content);
        $this->assertStringContainsString('/encyclopedia/CJC-1295', $cjc->content);
        $this->assertStringContainsString('/compare/cjc-1295-vs-ipamorelin', $cjc->content);
        $this->assertStringContainsString('/blog/how-to-verify-a-peptide-vendor-certificate-of-analysis', $cjc->content);

        $reta = Blog::where('slug', 'retatrutide-testing-coa-limits')->firstOrFail();
        $this->assertSame('2026-10-07', $reta->published_at->toDateString());
        $this->assertSame('Research', $reta->blog_type);
        $this->assertFalse((bool) $reta->is_featured);
        $this->assertStringContainsString('six cases of acute liver', $reta->content);
        $this->assertStringContainsString('R-10', $reta->content);
        $this->assertStringContainsString('R-20', $reta->content);
        $this->assertStringContainsString('Investigations are ongoing', $reta->content);
        $this->assertStringContainsString('possibly associated with a contaminant', $reta->content);
        $this->assertStringContainsString('does not prove', $reta->content);
        $this->assertStringContainsString('A 99% COA does not make a vial safe', $reta->content);
        $this->assertStringContainsString('does not</strong> reprint', $reta->content);
        $this->assertStringContainsString('/blog/how-to-verify-a-peptide-vendor-certificate-of-analysis', $reta->content);
        $this->assertStringContainsString('/encyclopedia/retatrutide', $reta->content);
        $this->assertStringNotContainsString('long-term', $reta->content);
        $this->assertStringContainsString('see the companion post:', $coa->content);
        $this->assertStringContainsString('This guide covers the basics plus shared-lot reuse', $coa->content);
        $this->assertStringContainsString('COA verification guide', $reta->content);

        foreach ([$coa, $cjc, $reta] as $blog) {
            $plain = html_entity_decode(strip_tags((string) $blog->content), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $faq = $blog->seo_schema[0] ?? null;
            $this->assertSame('FAQPage', $faq['@type'] ?? null);
            $this->assertNotEmpty($faq['mainEntity'] ?? null);
            foreach ($faq['mainEntity'] as $entity) {
                $this->assertStringContainsString($entity['name'], $plain);
                $this->assertStringContainsString($entity['acceptedAnswer']['text'], $plain);
            }
        }

        // Live row has no cover and an existing byline. Sync fills the cover
        // and replaces the body without inserting a second row or moving the date.
        $coa->author_name = 'Dr. Michael Torres';
        $coa->author_job = 'Quality Assurance Analyst';
        $coa->is_featured = true;
        $coa->published_at = '2026-04-06';
        $coa->image = null;
        $coa->introduction = 'HPLC purity of 96% or above is considered minimum research grade.';
        $coa->detailed_analysis = 'PeptideMaps vendor listings surface COA and testing information.';
        $coa->conclusion = 'Old conclusion.';
        $coa->save();

        $ids = [];
        foreach ($slugs as $slug) {
            $ids[$slug] = Blog::where('slug', $slug)->firstOrFail()->id;
        }
        $before = Blog::count();

        EducationalContentPublisher::sync();

        $this->assertSame($before, Blog::count());
        foreach ($slugs as $slug) {
            $this->assertSame(1, Blog::where('slug', $slug)->count());
            $again = Blog::where('slug', $slug)->firstOrFail();
            $this->assertSame($ids[$slug], $again->id);
            $this->assertSame('/images/educational/'.$slug.'.png', $again->image);
        }

        $coa = Blog::where('slug', 'how-to-verify-a-peptide-vendor-certificate-of-analysis')->firstOrFail();
        $this->assertSame('Dr. Michael Torres', $coa->author_name);
        $this->assertSame('Quality Assurance Analyst', $coa->author_job);
        $this->assertTrue((bool) $coa->is_featured);
        $this->assertSame('2026-04-06', $coa->published_at->toDateString());
        $this->assertNull($coa->introduction);
        $this->assertNull($coa->detailed_analysis);
        $this->assertNull($coa->conclusion);
        $this->assertStringContainsString('shared COA', $coa->content);
        $this->assertStringNotContainsString('minimum research grade', (string) $coa->content);
        $this->assertStringNotContainsString('PeptideMaps', (string) $coa->content);

        $page = $this->get('/blog/how-to-verify-a-peptide-vendor-certificate-of-analysis');
        $page->assertOk();
        $page->assertSee('How to Read a Peptide Vendor\'s Certificate of Analysis', false);
        $page->assertSee('https://peptidemap.com/blog/how-to-verify-a-peptide-vendor-certificate-of-analysis', false);
        $page->assertSee('janoshik.com\\/verify', false);
        $page->assertSee('blog\\/retatrutide-testing-coa-limits', false);
        $page->assertSee('/images/educational/how-to-verify-a-peptide-vendor-certificate-of-analysis.png', false);
        $page->assertSee('Does Peptidemap endorse Janoshik?', false);
        $page->assertDontSee('/workspace/', false);
        $page->assertDontSee('CMS paste', false);
        $page->assertDontSee('PeptideMaps', false);
        $page->assertDontSee('minimum research grade', false);
        $page->assertDontSee('forthcoming', false);
        $page->assertSee('see the companion post:', false);
        $page->assertSee('This guide covers the basics plus shared-lot reuse', false);

        $cjcPage = $this->get('/blog/cjc-1295-dac-vs-no-dac');
        $cjcPage->assertOk();
        $cjcPage->assertSee('CJC-1295 DAC vs No DAC: Naming Map, Half-Life Limits, and Blend-Vial Identity', false);
        $cjcPage->assertSee('https://peptidemap.com/blog/cjc-1295-dac-vs-no-dac', false);
        $cjcPage->assertSee('5.8\u20138.1 days', false);
        $cjcPage->assertSee('446262-90-4', false);
        $cjcPage->assertSee('863288-34-0', false);
        $cjcPage->assertSee('Modified GRF 1-29', false);
        $cjcPage->assertSee('/images/educational/cjc-1295-dac-vs-no-dac.png', false);
        $cjcPage->assertDontSee('/workspace/', false);
        $cjcPage->assertDontSee('which should you take', false);

        $retaPage = $this->get('/blog/retatrutide-testing-coa-limits');
        $retaPage->assertOk();
        $retaPage->assertSee('Retatrutide Testing and COA Limits: Research-Use Labels, Buyer Tests, and Victoria’s Alert', false);
        $retaPage->assertSee('https://peptidemap.com/blog/retatrutide-testing-coa-limits', false);
        $retaPage->assertSee('six cases of acute liver', false);
        $retaPage->assertSee('A 99% COA does not make a vial safe', false);
        $retaPage->assertSee('blog\\/how-to-verify-a-peptide-vendor-certificate-of-analysis', false);
        $retaPage->assertSee('/images/educational/retatrutide-testing-coa-limits.png', false);
        $retaPage->assertDontSee('/workspace/', false);
        $retaPage->assertDontSee('long-term', false);
        $retaPage->assertSee('COA verification guide', false);

        foreach ([$page, $cjcPage, $retaPage] as $rendered) {
            $renderedLower = strtolower($rendered->getContent());
            $this->assertStringNotContainsString('when shipped', $renderedLower);
            $this->assertStringNotContainsString('deepen', $renderedLower);
            $this->assertStringNotContainsString('forthcoming', $renderedLower);
            $this->assertStringNotContainsString('/workspace/', $renderedLower);
        }

        $this->get('/sitemap.xml')->assertOk()
            ->assertSee('https://peptidemap.com/blog/how-to-verify-a-peptide-vendor-certificate-of-analysis', false)
            ->assertSee('https://peptidemap.com/blog/cjc-1295-dac-vs-no-dac', false)
            ->assertSee('https://peptidemap.com/blog/retatrutide-testing-coa-limits', false);
    }

    public function test_bpc_157_vs_ghk_cu_publishes_once_with_cover_and_matching_faq(): void
    {
        $slug = 'bpc-157-vs-ghk-cu';
        $cover = '/images/educational/'.$slug.'.png';

        $this->assertSame(1, Blog::where('slug', $slug)->count());
        $blog = Blog::where('slug', $slug)->firstOrFail();
        $this->assertSame('BPC-157 vs GHK-Cu: Identity, Evidence Levels, and Regulatory Status', $blog->title);
        $this->assertSame('BPC-157 and GHK-Cu share a skin-and-recovery shelf but not a molecule or an evidence base. Identity, mechanisms as hypotheses, topical vs injectable evidence, FDA and WADA status, and CoA limits.', $blog->description);
        $this->assertSame('BPC-157 vs GHK-Cu: Identity, Evidence, and FDA Status', $blog->seo_page_title);
        $this->assertSame('BPC-157 is mostly rodent data; GHK-Cu human data are mostly topical. Compare identity, evidence, FDA compounding, and WADA status. Educational only.', $blog->seo_description);
        $this->assertSame($blog->seo_page_title, $blog->seo_og_title);
        $this->assertSame($blog->seo_description, $blog->seo_og_description);
        $this->assertSame($cover, $blog->image);
        $this->assertSame('https://peptidemap.com'.$cover, $blog->seo_og_image);
        $this->assertSame('2026-10-11', $blog->published_at->toDateString());
        $this->assertSame('Research', $blog->blog_type);
        $this->assertSame('10 Min Read', $blog->read_time);
        $this->assertSame('Peptidemap', $blog->author_name);
        $this->assertFalse((bool) $blog->is_featured);
        $this->assertSame('published', $blog->status);
        $this->assertNull($blog->introduction);
        $this->assertNull($blog->detailed_analysis);
        $this->assertNull($blog->conclusion);
        $this->assertFileExists(public_path('images/educational/'.$slug.'.png'));
        $this->assertFileExists(resource_path('content/educational/'.$slug.'.md'));
        $this->assertFileExists(resource_path('content/educational/images/'.$slug.'.png'));

        $markdown = (string) file_get_contents(resource_path('content/educational/'.$slug.'.md'));
        $this->assertStringNotContainsString('<!--', $markdown);
        $this->assertStringNotContainsString('/workspace', $markdown);
        $this->assertDoesNotMatchRegularExpression('/\A---\n/', $markdown);
        $this->assertDoesNotMatchRegularExpression('/^# [^#]/m', $markdown);

        $this->assertStringNotContainsString('<!--', (string) $blog->content);
        $this->assertStringNotContainsString('/workspace', (string) $blog->content);
        $this->assertStringNotContainsString('/workspace', (string) $blog->description);
        $this->assertStringNotContainsString('/workspace', (string) $blog->image);
        $this->assertStringNotContainsString('CMS paste', (string) $blog->content);
        $this->assertStringNotContainsString('CHANGES', (string) $blog->content);
        $this->assertStringNotContainsString('Note for Meta Optimizer', (string) $blog->content);

        $plain = html_entity_decode(strip_tags((string) $blog->content), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $faq = $blog->seo_schema[0] ?? null;
        $this->assertSame('FAQPage', $faq['@type'] ?? null);
        $this->assertSame('https://peptidemap.com/blog/bpc-157-vs-ghk-cu#faq', $faq['@id'] ?? null);
        $this->assertCount(6, $faq['mainEntity'] ?? []);
        foreach ($faq['mainEntity'] as $entity) {
            $this->assertStringContainsString($entity['name'], $plain);
            $this->assertSame(
                $entity['acceptedAnswer']['text'],
                $this->visibleFaqAnswer($plain, $entity['name'])
            );
        }

        $id = $blog->id;
        $before = Blog::count();
        EducationalContentPublisher::sync();
        $this->assertSame($before, Blog::count());
        $this->assertSame(1, Blog::where('slug', $slug)->count());
        $again = Blog::where('slug', $slug)->firstOrFail();
        $this->assertSame($id, $again->id);
        $this->assertSame($cover, $again->image);
        $this->assertSame('2026-10-11', $again->published_at->toDateString());
        $this->assertFalse((bool) $again->is_featured);

        $page = $this->get('/blog/'.$slug);
        $page->assertOk();
        $page->assertSee('BPC-157 vs GHK-Cu: Identity, Evidence, and FDA Status', false);
        $page->assertSee('Identity, Evidence Levels, and Regulatory Status', false);
        $page->assertSee('https://peptidemap.com/blog/bpc-157-vs-ghk-cu', false);
        $page->assertSee($cover, false);
        $page->assertSee('Are BPC-157 and GHK-Cu related?', false);
        $page->assertSee('How does the human evidence differ?', false);
        $page->assertDontSee('/workspace', false);
        $page->assertDontSee('CMS paste', false);
        $page->assertDontSee('CHANGES', false);
        $page->assertInertia(fn ($inertia) => $inertia
            ->where('blog.slug', $slug)
            ->where('blog.image', $cover)
            ->where('blog.content', function ($html) {
                return is_string($html)
                    && ! str_contains($html, '<!--')
                    && ! str_contains($html, '/workspace');
            })
        );

        $this->get('/sitemap.xml')->assertOk()
            ->assertSee('https://peptidemap.com/blog/bpc-157-vs-ghk-cu', false);
    }

    public function test_aod_9604_vs_tesamorelin_publishes_once_with_cover_and_matching_faq(): void
    {
        $slug = 'aod-9604-vs-tesamorelin';
        $cover = '/images/educational/'.$slug.'.png';

        $this->assertSame(1, Blog::where('slug', $slug)->count());
        $blog = Blog::where('slug', $slug)->firstOrFail();
        $this->assertSame('AOD-9604 vs Tesamorelin: GH Fragment vs GHRH Analog, Evidence, and Status', $blog->title);
        $this->assertSame('AOD-9604 and tesamorelin share a "fat loss" shelf but not a class or an evidence tier. An hGH fragment vs a GHRH analog: identity, proposed mechanisms, human trials, FDA, compounding, WADA status, and CoA limits.', $blog->description);
        $this->assertSame('AOD-9604 vs Tesamorelin: Class, Evidence, and FDA Status', $blog->seo_page_title);
        $this->assertSame('AOD-9604 is an hGH fragment whose obesity program ended; tesamorelin is a GHRH analog with one FDA-labeled use. Compare evidence, FDA, and WADA status.', $blog->seo_description);
        $this->assertSame(151, strlen((string) $blog->seo_description));
        $this->assertSame($blog->seo_page_title, $blog->seo_og_title);
        $this->assertSame($blog->seo_description, $blog->seo_og_description);
        $this->assertSame($cover, $blog->image);
        $this->assertSame('https://peptidemap.com'.$cover, $blog->seo_og_image);
        $this->assertSame('2026-10-12', $blog->published_at->toDateString());
        $this->assertSame('Research', $blog->blog_type);
        $this->assertSame('11 Min Read', $blog->read_time);
        $this->assertSame('Peptidemap', $blog->author_name);
        $this->assertFalse((bool) $blog->is_featured);
        $this->assertSame('published', $blog->status);
        $this->assertNull($blog->introduction);
        $this->assertNull($blog->detailed_analysis);
        $this->assertNull($blog->conclusion);
        $this->assertFileExists(public_path('images/educational/'.$slug.'.png'));
        $this->assertFileExists(resource_path('content/educational/'.$slug.'.md'));
        $this->assertFileExists(resource_path('content/educational/images/'.$slug.'.png'));

        $markdown = (string) file_get_contents(resource_path('content/educational/'.$slug.'.md'));
        $this->assertStringNotContainsString('<!--', $markdown);
        $this->assertStringNotContainsString('/workspace', $markdown);
        $this->assertDoesNotMatchRegularExpression('/\A---\n/', $markdown);
        $this->assertDoesNotMatchRegularExpression('/^# [^#]/m', $markdown);

        $this->assertStringNotContainsString('<!--', (string) $blog->content);
        $this->assertStringNotContainsString('/workspace', (string) $blog->content);
        $this->assertStringNotContainsString('/workspace', (string) $blog->description);
        $this->assertStringNotContainsString('/workspace', (string) $blog->image);
        $this->assertStringNotContainsString('CMS paste', (string) $blog->content);
        $this->assertStringNotContainsString('CHANGES', (string) $blog->content);
        $this->assertStringNotContainsString('Note for Meta Optimizer', (string) $blog->content);

        $plain = html_entity_decode(strip_tags((string) $blog->content), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $faq = $blog->seo_schema[0] ?? null;
        $this->assertSame('FAQPage', $faq['@type'] ?? null);
        $this->assertSame('https://peptidemap.com/blog/aod-9604-vs-tesamorelin#faq', $faq['@id'] ?? null);
        $this->assertCount(6, $faq['mainEntity'] ?? []);
        foreach ($faq['mainEntity'] as $entity) {
            $this->assertStringContainsString($entity['name'], $plain);
            $this->assertSame(
                $entity['acceptedAnswer']['text'],
                $this->visibleFaqAnswer($plain, $entity['name'])
            );
        }

        $id = $blog->id;
        $before = Blog::count();
        EducationalContentPublisher::sync();
        $this->assertSame($before, Blog::count());
        $this->assertSame(1, Blog::where('slug', $slug)->count());
        $again = Blog::where('slug', $slug)->firstOrFail();
        $this->assertSame($id, $again->id);
        $this->assertSame($cover, $again->image);
        $this->assertSame('2026-10-12', $again->published_at->toDateString());
        $this->assertFalse((bool) $again->is_featured);

        $page = $this->get('/blog/'.$slug);
        $page->assertOk();
        $page->assertSee('AOD-9604 vs Tesamorelin: Class, Evidence, and FDA Status', false);
        $page->assertSee('GH Fragment vs GHRH Analog, Evidence, and Status', false);
        $page->assertSee('https://peptidemap.com/blog/aod-9604-vs-tesamorelin', false);
        $page->assertSee($cover, false);
        $page->assertSee('Are AOD-9604 and tesamorelin the same kind of peptide?', false);
        $page->assertSee('Is either FDA-approved?', false);
        $page->assertDontSee('/workspace', false);
        $page->assertDontSee('CMS paste', false);
        $page->assertDontSee('CHANGES', false);
        $page->assertInertia(fn ($inertia) => $inertia
            ->where('blog.slug', $slug)
            ->where('blog.image', $cover)
            ->where('blog.content', function ($html) {
                return is_string($html)
                    && ! str_contains($html, '<!--')
                    && ! str_contains($html, '/workspace');
            })
        );

        $this->get('/sitemap.xml')->assertOk()
            ->assertSee('https://peptidemap.com/blog/aod-9604-vs-tesamorelin', false);
    }

    public function test_orforglipron_vs_oral_semaglutide_publishes_once_with_cover_and_matching_faq(): void
    {
        $slug = 'orforglipron-vs-oral-semaglutide';
        $cover = '/images/educational/'.$slug.'.png';

        $this->assertSame(1, Blog::where('slug', $slug)->count());
        $blog = Blog::where('slug', $slug)->firstOrFail();
        $this->assertSame('Orforglipron vs Oral Semaglutide: What the ACHIEVE-3 Head-to-Head Trial Reported', $blog->title);
        $this->assertSame('Orforglipron is a non-peptide small-molecule GLP-1 pill; oral semaglutide is a peptide tablet made with the absorption enhancer SNAC. ACHIEVE-3 compared them for 52 weeks in type 2 diabetes. Estimand-labelled HbA1c and weight results, tolerability as published, and FDA status. Educational only.', $blog->description);
        $this->assertSame('Orforglipron vs Oral Semaglutide: ACHIEVE-3 and FDA Status', $blog->seo_page_title);
        $this->assertSame('ACHIEVE-3 compared orforglipron with oral semaglutide in type 2 diabetes for 52 weeks. HbA1c and weight by estimand, GI events, and FDA status.', $blog->seo_description);
        $this->assertSame('Orforglipron vs Oral Semaglutide: ACHIEVE-3 and FDA Status', $blog->seo_og_title);
        $this->assertSame('Orforglipron vs oral semaglutide in the 52-week ACHIEVE-3 trial: estimand-labelled HbA1c and weight results, tolerability, and US FDA status.', $blog->seo_og_description);
        $this->assertSame($cover, $blog->image);
        $this->assertSame('https://peptidemap.com'.$cover, $blog->seo_og_image);
        $this->assertSame('2026-10-19', $blog->published_at->toDateString());
        $this->assertSame('Research', $blog->blog_type);
        $this->assertSame('13 Min Read', $blog->read_time);
        $markdown = (string) file_get_contents(resource_path('content/educational/'.$slug.'.md'));
        $this->assertSame(2897, $this->renderedWordCount($markdown));
        $this->assertSame((int) ceil(2897 / 230).' Min Read', $blog->read_time);
        $this->assertStringContainsString(
            'https://peptidemap.com/compare/orforglipron-vs-oral-semaglutide',
            $markdown
        );
        $this->assertSame('Peptidemap', $blog->author_name);
        $this->assertFalse((bool) $blog->is_featured);
        $this->assertSame('published', $blog->status);
        $this->assertNull($blog->introduction);
        $this->assertNull($blog->detailed_analysis);
        $this->assertNull($blog->conclusion);
        $this->assertFileExists(public_path('images/educational/'.$slug.'.png'));
        $this->assertFileExists(resource_path('content/educational/'.$slug.'.md'));
        $this->assertFileExists(resource_path('content/educational/images/'.$slug.'.png'));

        $markdown = (string) file_get_contents(resource_path('content/educational/'.$slug.'.md'));
        $this->assertStringNotContainsString('<!--', $markdown);
        $this->assertStringNotContainsString('/workspace', $markdown);
        $this->assertDoesNotMatchRegularExpression('/\A---\n/', $markdown);
        $this->assertDoesNotMatchRegularExpression('/^# [^#]/m', $markdown);
        $this->assertDoesNotMatchRegularExpression('/\d+(?:\.\d+)?\s*mg/', $markdown);
        $this->assertStringContainsString('treatment-regimen estimand (company-reported)', $markdown);
        $this->assertStringContainsString('Lilly, 26 February 2026 (company-reported)', $markdown);
        $this->assertStringContainsString('On the efficacy-estimand (on-treatment) data posted on ClinicalTrials.gov, at least 10% weight loss was reached by', $markdown);
        $this->assertStringContainsString('Lancet abstract (counts; percentages computed, matching Lilly)', $markdown);
        $this->assertStringContainsString('the European Commission decision is pending', $markdown);
        $this->assertStringContainsString('not substitutable on a mg-to-mg basis', $markdown);
        $this->assertStringContainsString('https://www.ema.europa.eu/en/medicines/human/EPAR/foundayo', $markdown);

        $this->assertStringNotContainsString('<!--', (string) $blog->content);
        $this->assertStringNotContainsString('/workspace', (string) $blog->content);
        $this->assertStringNotContainsString('/workspace', (string) $blog->description);
        $this->assertStringNotContainsString('/workspace', (string) $blog->image);
        $this->assertStringNotContainsString('CMS paste', (string) $blog->content);
        $this->assertStringNotContainsString('CHANGES', (string) $blog->content);
        $this->assertStringNotContainsString('Note for Meta Optimizer', (string) $blog->content);

        $plain = html_entity_decode(strip_tags((string) $blog->content), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $faq = $blog->seo_schema[0] ?? null;
        $this->assertSame('FAQPage', $faq['@type'] ?? null);
        $this->assertSame('https://peptidemap.com/blog/orforglipron-vs-oral-semaglutide#faq', $faq['@id'] ?? null);
        $this->assertCount(7, $faq['mainEntity'] ?? []);
        foreach ($faq['mainEntity'] as $entity) {
            $this->assertStringContainsString($entity['name'], $plain);
            $this->assertSame(
                $entity['acceptedAnswer']['text'],
                $this->visibleFaqAnswer($plain, $entity['name'])
            );
        }
        $weight = collect($faq['mainEntity'])->firstWhere('name', 'How much weight change was reported?');
        $this->assertSame(
            'Under the efficacy estimand, mean weight change was 6.7% and 9.2% with orforglipron vs 3.7% and 5.3% with oral semaglutide. Under the treatment-regimen estimand, company-reported by Lilly, the figures were 6.1% and 8.2% vs 3.9% and 5.3%. Baseline weight averaged 97.0 kg.',
            $weight['acceptedAnswer']['text'] ?? null
        );
        $this->assertStringContainsString(
            'Treatment-regimen weight (company-reported): −6.1% and −8.2% vs −3.9% and −5.3%.',
            implode("\n", $blog->key_points)
        );

        $id = $blog->id;
        $before = Blog::count();
        EducationalContentPublisher::sync();
        $this->assertSame($before, Blog::count());
        $this->assertSame(1, Blog::where('slug', $slug)->count());
        $again = Blog::where('slug', $slug)->firstOrFail();
        $this->assertSame($id, $again->id);
        $this->assertSame($cover, $again->image);
        $this->assertSame('2026-10-19', $again->published_at->toDateString());
        $this->assertFalse((bool) $again->is_featured);

        $page = $this->get('/blog/'.$slug);
        $page->assertOk();
        $page->assertSee('Orforglipron vs Oral Semaglutide: ACHIEVE-3 and FDA Status', false);
        $page->assertSee('What the ACHIEVE-3 Head-to-Head Trial Reported', false);
        $page->assertSee('https://peptidemap.com/blog/orforglipron-vs-oral-semaglutide', false);
        $page->assertSee($cover, false);
        $page->assertSee('What did ACHIEVE-3 compare?', false);
        $page->assertSee('Are both FDA-approved?', false);
        $page->assertSee('company-reported by Lilly, the figures were 6.1% and 8.2% vs 3.9% and 5.3%', false);
        $page->assertDontSee('/workspace', false);
        $page->assertDontSee('CMS paste', false);
        $page->assertDontSee('CHANGES', false);
        $page->assertInertia(fn ($inertia) => $inertia
            ->where('blog.slug', $slug)
            ->where('blog.image', $cover)
            ->where('blog.content', function ($html) {
                return is_string($html)
                    && ! str_contains($html, '<!--')
                    && ! str_contains($html, '/workspace');
            })
        );

        $this->get('/sitemap.xml')->assertOk()
            ->assertSee('https://peptidemap.com/blog/orforglipron-vs-oral-semaglutide', false);
    }

    public function test_cagrisema_vs_tirzepatide_publishes_once_with_cover_and_matching_faq(): void
    {
        $slug = 'cagrisema-vs-tirzepatide';
        $cover = '/images/educational/'.$slug.'.png';
        $seoDescription = 'Company-reported REDEFINE 4: CagriSema missed non-inferiority vs tirzepatide (23.0% vs 25.5%, efficacy estimand). REDEFINE 1 context, safety, FDA status.';
        $ogDescription = 'CagriSema missed non-inferiority vs tirzepatide in REDEFINE 4 (company-reported). Estimand-labelled results, REDEFINE 1 context, and FDA status.';

        $this->assertSame(1, Blog::where('slug', $slug)->count());
        $blog = Blog::where('slug', $slug)->firstOrFail();
        $this->assertSame('CagriSema vs Tirzepatide: What REDEFINE 4 Showed, and What It Didn’t', $blog->title);
        $this->assertSame('CagriSema pairs an amylin analogue with semaglutide; tirzepatide is a single GIP/GLP-1 agonist. In the open-label REDEFINE 4 trial, CagriSema missed its non-inferiority endpoint vs tirzepatide. Estimand-labelled results, REDEFINE 1 context, safety as published, and FDA status. Educational only.', $blog->description);
        $this->assertSame('CagriSema vs Tirzepatide: REDEFINE 4 Results and FDA Status', $blog->seo_page_title);
        $this->assertSame($seoDescription, $blog->seo_description);
        $this->assertSame(153, strlen((string) $blog->seo_description));
        $this->assertSame($blog->seo_page_title, $blog->seo_og_title);
        $this->assertSame($ogDescription, $blog->seo_og_description);
        $this->assertSame(144, strlen((string) $blog->seo_og_description));
        $this->assertSame($cover, $blog->image);
        $this->assertSame('https://peptidemap.com'.$cover, $blog->seo_og_image);
        $this->assertSame('2026-10-19', $blog->published_at->toDateString());
        $this->assertSame('Research', $blog->blog_type);
        $this->assertSame('12 Min Read', $blog->read_time);
        $this->assertSame('Peptidemap', $blog->author_name);
        $this->assertFalse((bool) $blog->is_featured);
        $this->assertSame('published', $blog->status);
        $this->assertNull($blog->introduction);
        $this->assertNull($blog->detailed_analysis);
        $this->assertNull($blog->conclusion);
        $this->assertSame(
            'REDEFINE 4 at week 84 (company-reported): efficacy estimand 23.0% vs 25.5%; treatment-regimen estimand 20.2% vs 23.6% (CagriSema vs tirzepatide). Arm-level safety and discontinuation data have not been published.',
            $blog->key_points[2] ?? null
        );
        $this->assertFileExists(public_path('images/educational/'.$slug.'.png'));
        $this->assertFileExists(resource_path('content/educational/'.$slug.'.md'));
        $this->assertFileExists(resource_path('content/educational/images/'.$slug.'.png'));

        $markdown = (string) file_get_contents(resource_path('content/educational/'.$slug.'.md'));
        $this->assertStringNotContainsString('<!--', $markdown);
        $this->assertStringNotContainsString('/workspace', $markdown);
        $this->assertDoesNotMatchRegularExpression('/\A---\n/', $markdown);
        $this->assertDoesNotMatchRegularExpression('/^# [^#]/m', $markdown);
        $this->assertStringContainsString('Novo Nordisk announced company-reported headline results on 23 February 2026. They have not been peer-reviewed.', $markdown);
        $this->assertStringContainsString('| REDEFINE 4, week 84 (company-reported) |', $markdown);
        $this->assertStringContainsString('809 randomized adults without diabetes, with obesity and at least one comorbidity', $markdown);
        $this->assertStringContainsString('the full combination dose tested in REDEFINE 1 and 2 (the dose in the US filing)', $markdown);
        $this->assertStringContainsString("tirzepatide's highest maintenance dose", $markdown);
        $this->assertStringContainsString('Novo said CagriSema met weight superiority and HbA1c non-inferiority in REIMAGINE 5.', $markdown);
        $this->assertStringContainsString('Form 6-K, 4 August 2026', $markdown);
        $this->assertStringNotContainsString('globenewswire.com/de/', $markdown);
        $this->assertStringNotContainsString('/compare/retatrutide-vs-tirzepatide', $markdown);
        $this->assertStringNotContainsString('Retatrutide listings', $markdown);

        $this->assertStringNotContainsString('<!--', (string) $blog->content);
        $this->assertStringNotContainsString('/workspace', (string) $blog->content);
        $this->assertStringNotContainsString('/workspace', (string) $blog->description);
        $this->assertStringNotContainsString('/workspace', (string) $blog->image);
        $this->assertStringNotContainsString('CMS paste', (string) $blog->content);
        $this->assertStringNotContainsString('CHANGES', (string) $blog->content);
        $this->assertStringNotContainsString('Note for Meta Optimizer', (string) $blog->content);

        $plain = html_entity_decode(strip_tags((string) $blog->content), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $faq = $blog->seo_schema[0] ?? null;
        $this->assertSame('FAQPage', $faq['@type'] ?? null);
        $this->assertSame('https://peptidemap.com/blog/cagrisema-vs-tirzepatide#faq', $faq['@id'] ?? null);
        $this->assertCount(7, $faq['mainEntity'] ?? []);
        foreach ($faq['mainEntity'] as $entity) {
            $this->assertStringContainsString($entity['name'], $plain);
            $this->assertSame(
                $entity['acceptedAnswer']['text'],
                $this->visibleFaqAnswer($plain, $entity['name'])
            );
        }
        $this->assertSame(
            'No. In company-reported headline results, Novo Nordisk said non-inferiority was not achieved. Mean weight reduction was 23.0% with CagriSema vs 25.5% with tirzepatide under the efficacy estimand, and 20.2% vs 23.6% under the treatment-regimen estimand. Those figures are from one head-to-head trial and should not be compared with numbers from other trials.',
            $faq['mainEntity'][2]['acceptedAnswer']['text'] ?? null
        );

        $id = $blog->id;
        $before = Blog::count();
        EducationalContentPublisher::sync();
        $this->assertSame($before, Blog::count());
        $this->assertSame(1, Blog::where('slug', $slug)->count());
        $again = Blog::where('slug', $slug)->firstOrFail();
        $this->assertSame($id, $again->id);
        $this->assertSame($cover, $again->image);
        $this->assertSame('2026-10-19', $again->published_at->toDateString());
        $this->assertFalse((bool) $again->is_featured);

        $page = $this->get('/blog/'.$slug);
        $page->assertOk();
        $page->assertSee('CagriSema vs Tirzepatide: REDEFINE 4 Results and FDA Status', false);
        $page->assertSee('What REDEFINE 4 Showed', false);
        $page->assertSee('https://peptidemap.com/blog/cagrisema-vs-tirzepatide', false);
        $page->assertSee($cover, false);
        $page->assertSee('Is CagriSema FDA-approved?', false);
        $page->assertSee('Did CagriSema meet its primary endpoint against tirzepatide?', false);
        $page->assertSee('company-reported headline results', false);
        $page->assertDontSee('/workspace', false);
        $page->assertDontSee('CMS paste', false);
        $page->assertDontSee('CHANGES', false);
        $page->assertDontSee('globenewswire.com/de/', false);
        $page->assertDontSee('/compare/retatrutide-vs-tirzepatide', false);
        $page->assertInertia(fn ($inertia) => $inertia
            ->where('blog.slug', $slug)
            ->where('blog.image', $cover)
            ->where('blog.readTime', '12 Min Read')
            ->where('blog.content', function ($html) {
                return is_string($html)
                    && ! str_contains($html, '<!--')
                    && ! str_contains($html, '/workspace')
                    && str_contains($html, 'company-reported')
                    && str_contains($html, 'REIMAGINE 4');
            })
        );

        $this->get('/sitemap.xml')->assertOk()
            ->assertSee('https://peptidemap.com/blog/cagrisema-vs-tirzepatide', false);
    }

    public function test_compounded_glp_1_status_publishes_once_with_cover_and_matching_faq(): void
    {
        $slug = 'compounded-glp-1-status';
        $cover = '/images/educational/'.$slug.'.png';
        $h1 = 'Compounded GLP-1 Status: Shortage Resolution, Grace Periods and What FDA Did Next';
        $seoTitle = 'Compounded GLP-1 Status: Shortages, Courts, 2026 FDA Moves';
        $seoDescription = 'Dated timeline of FDA’s tirzepatide and semaglutide shortage decisions, 503A/503B grace periods, OFA v. FDA rulings and 2026 GLP-1 compounding actions.';
        $ogDescription = 'How the tirzepatide and semaglutide shortages ended, the 503A and 503B wind-down dates, the court rulings, and FDA’s 2026 GLP-1 compounding actions.';

        $this->assertSame(1, Blog::where('slug', $slug)->count());
        $blog = Blog::where('slug', $slug)->firstOrFail();
        $this->assertSame($h1, $blog->title);
        $this->assertSame('FDA resolved the tirzepatide shortage on 19 December 2024 and the semaglutide shortage on 21 February 2025. The dated 503A and 503B grace periods, the essentially-a-copy and bulks rules, the OFA v. FDA rulings, and FDA’s 2026 actions, from primary sources. Educational only.', $blog->description);
        $this->assertSame($seoTitle, $blog->seo_page_title);
        $this->assertSame($seoDescription, $blog->seo_description);
        $this->assertSame(58, strlen($seoTitle));
        $this->assertSame($blog->seo_page_title, $blog->seo_og_title);
        $this->assertSame($ogDescription, $blog->seo_og_description);
        $this->assertSame($cover, $blog->image);
        $this->assertSame('https://peptidemap.com'.$cover, $blog->seo_og_image);
        $this->assertSame('2026-10-19', $blog->published_at->toDateString());
        $this->assertSame('Research', $blog->blog_type);
        $this->assertSame('14 Min Read', $blog->read_time);
        $this->assertSame('Peptidemap', $blog->author_name);
        $this->assertFalse((bool) $blog->is_featured);
        $this->assertSame('published', $blog->status);
        $this->assertNull($blog->introduction);
        $this->assertNull($blog->detailed_analysis);
        $this->assertNull($blog->conclusion);
        $this->assertSame(
            ['Compounding', 'GLP-1', 'Semaglutide', 'Tirzepatide', 'FDA', '503A', '503B'],
            $blog->tags
        );
        $this->assertSame(
            'The Fifth Circuit affirmed judgment for FDA in both OFA v. FDA cases on 27 August 2026, in unpublished opinions.',
            $blog->key_points[3] ?? null
        );
        $this->assertFileExists(public_path('images/educational/'.$slug.'.png'));
        $this->assertFileExists(resource_path('content/educational/'.$slug.'.md'));
        $this->assertFileExists(resource_path('content/educational/images/'.$slug.'.png'));

        $markdown = (string) file_get_contents(resource_path('content/educational/'.$slug.'.md'));
        $this->assertStringNotContainsString('<!--', $markdown);
        $this->assertStringNotContainsString('/workspace', $markdown);
        $this->assertDoesNotMatchRegularExpression('/\A---\n/', $markdown);
        $this->assertDoesNotMatchRegularExpression('/^# [^#]/m', $markdown);
        $this->assertStringNotContainsString('/compare/tirzepatide', $markdown);
        $this->assertStringNotContainsString('/compare/semaglutide', $markdown);
        $this->assertStringContainsString('## FAQ', $markdown);
        $this->assertStringContainsString('Status: proposed, not final.', $markdown);

        $this->assertStringNotContainsString('<!--', (string) $blog->content);
        $this->assertStringNotContainsString('/workspace', (string) $blog->content);
        $this->assertStringNotContainsString('/workspace', (string) $blog->description);
        $this->assertStringNotContainsString('/workspace', (string) $blog->image);
        $this->assertStringNotContainsString('CMS paste', (string) $blog->content);
        $this->assertStringNotContainsString('CHANGES', (string) $blog->content);
        $this->assertStringNotContainsString('Note for Meta Optimizer', (string) $blog->content);
        $this->assertStringNotContainsString('/compare/tirzepatide', (string) $blog->content);
        $this->assertStringNotContainsString('/compare/semaglutide', (string) $blog->content);

        $plain = html_entity_decode(strip_tags((string) $blog->content), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $faq = $blog->seo_schema[0] ?? null;
        $this->assertSame('FAQPage', $faq['@type'] ?? null);
        $this->assertSame('https://schema.org', $faq['@context'] ?? null);
        $this->assertSame('https://peptidemap.com/blog/compounded-glp-1-status#faq', $faq['@id'] ?? null);
        $this->assertCount(7, $faq['mainEntity'] ?? []);
        foreach ($faq['mainEntity'] as $entity) {
            $this->assertStringContainsString($entity['name'], $plain);
            $this->assertSame(
                $entity['acceptedAnswer']['text'],
                $this->visibleFaqAnswer($plain, $entity['name'])
            );
        }
        $this->assertSame(
            'Not entirely, but it removes the shortage pathway. Under 503A, a pharmacy may not compound essentially a copy of a commercially available drug regularly or in inordinate amounts, and FDA generally treats a drug as commercially available once its shortage is resolved. Under 503B, outsourcing facilities cannot compound from bulk substances unless the substance is on the 503B bulks list or the drug is on the shortage list, and FDA says tirzepatide and semaglutide are on neither.',
            $faq['mainEntity'][2]['acceptedAnswer']['text'] ?? null
        );

        $id = $blog->id;
        $before = Blog::count();
        EducationalContentPublisher::sync();
        $this->assertSame($before, Blog::count());
        $this->assertSame(1, Blog::where('slug', $slug)->count());
        $again = Blog::where('slug', $slug)->firstOrFail();
        $this->assertSame($id, $again->id);
        $this->assertSame($cover, $again->image);
        $this->assertSame('2026-10-19', $again->published_at->toDateString());
        $this->assertFalse((bool) $again->is_featured);

        $page = $this->get('/blog/'.$slug);
        $page->assertOk();
        $page->assertSee($h1, false);
        $page->assertSee($seoTitle, false);
        $page->assertSee('https://peptidemap.com/blog/compounded-glp-1-status#faq', false);
        $page->assertSee('https://peptidemap.com/blog/compounded-glp-1-status', false);
        $page->assertSee($cover, false);
        $page->assertSee('When did FDA resolve the tirzepatide and semaglutide shortages?', false);
        $page->assertSee('Is research-labelled semaglutide or tirzepatide the same as compounded?', false);
        $page->assertSee('14 Min Read', false);
        $page->assertDontSee('/workspace', false);
        $page->assertDontSee('CMS paste', false);
        $page->assertDontSee('CHANGES', false);
        $page->assertDontSee('/compare/tirzepatide', false);
        $page->assertDontSee('/compare/semaglutide', false);
        $page->assertInertia(fn ($inertia) => $inertia
            ->where('blog.slug', $slug)
            ->where('blog.title', $h1)
            ->where('blog.image', $cover)
            ->where('blog.readTime', '14 Min Read')
            ->where('blog.content', function ($html) {
                return is_string($html)
                    && ! str_contains($html, '<!--')
                    && ! str_contains($html, '/workspace')
                    && ! str_contains($html, '/compare/tirzepatide')
                    && ! str_contains($html, '/compare/semaglutide')
                    && str_contains($html, 'Status: proposed, not final.');
            })
        );

        $schema = json_encode($faq, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $this->assertIsString($schema);
        $page->assertSee($schema, false);

        $this->get('/sitemap.xml')->assertOk()
            ->assertSee('https://peptidemap.com/blog/compounded-glp-1-status', false);
    }

    public function test_retatrutide_side_effects_trial_data_publishes_once_with_cover_and_matching_faq(): void
    {
        $slug = 'retatrutide-side-effects-trial-data';
        $cover = '/images/educational/'.$slug.'.png';
        $h1 = 'Retatrutide Side Effects: What the Trial Publications Report';
        $seoTitle = 'Retatrutide Side Effects: GI, Heart Rate, Dysesthesia Data';
        $seoDescription = 'Retatrutide adverse events from phase 2 papers, the published TRIUMPH-1 and TRIUMPH-2 papers, and other company-reported readouts. Educational only.';

        $this->assertSame(1, Blog::where('slug', $slug)->count());
        $blog = Blog::where('slug', $slug)->firstOrFail();
        $this->assertSame($h1, $blog->title);
        $this->assertSame('Adverse events from the retatrutide phase 2 papers, the published TRIUMPH-1 and TRIUMPH-2 papers, and other company-reported TRIUMPH readouts: GI events, discontinuation, heart rate and dysesthesia.', $blog->description);
        $this->assertSame($seoTitle, $blog->seo_page_title);
        $this->assertSame($seoDescription, $blog->seo_description);
        $this->assertSame(58, strlen($seoTitle));
        $this->assertSame($blog->seo_page_title, $blog->seo_og_title);
        // og_description names the NEJM knee-OA paper (16 Nov 2026); seo_description is unchanged.
        $ogDescription = 'Retatrutide adverse events from phase 2, TRIUMPH-1, TRIUMPH-2 and the NEJM knee-OA paper (TRIUMPH-4 + TRIUMPH-1-OA), plus company data. Educational only.';
        $this->assertSame($ogDescription, $blog->seo_og_description);
        $this->assertSame(153, strlen($ogDescription));
        $this->assertLessThanOrEqual(155, strlen($ogDescription));
        $this->assertDoesNotMatchRegularExpression('/\b(price|prices|pricing|coupon|buy|cheap|deal|best|better|superior)\b/i', $ogDescription);
        $this->assertSame($cover, $blog->image);
        $this->assertSame('https://peptidemap.com'.$cover, $blog->seo_og_image);
        $this->assertSame('2026-10-19', $blog->published_at->toDateString());
        $this->assertSame('Research', $blog->blog_type);
        $this->assertSame('21 Min Read', $blog->read_time);
        $this->assertSame('Peptidemap', $blog->author_name);
        $this->assertFalse((bool) $blog->is_featured);
        $this->assertSame('published', $blog->status);
        $this->assertNull($blog->introduction);
        $this->assertNull($blog->detailed_analysis);
        $this->assertNull($blog->conclusion);
        $this->assertSame(
            ['Retatrutide', 'Adverse events', 'TRIUMPH', 'Clinical trials', 'RUO'],
            $blog->tags
        );
        $this->assertSame([
            'Gastrointestinal events were the most common adverse events in every retatrutide trial reviewed, and were dose-related in the phase 2 papers.',
            'Discontinuation due to adverse events in the TRIUMPH-2 paper was 4%, 12% and 8% across the lowest, middle and highest dose arms vs 5% with placebo.',
            'Both phase 2 papers report a heart-rate rise that peaked and then declined during treatment; the TRIUMPH-1 NEJM paper reports a pulse-rate peak at week 20 (appendix Figure S22), with week-80 changes of 1.5, 2.7 and 2.6 bpm vs −0.3 with placebo (appendix Table S12).',
            'Phase 3 trials report dysesthesia, which Lilly defines as skin burning sensation and related events; mechanism, onset and duration are not characterized.',
            'Several phase 3 figures are company-reported, not peer reviewed, and are labelled that way.',
            'Research-labelled retatrutide is not the trial drug, is not approved, and is not described by these data.',
        ], $blog->key_points);
        $this->assertFileExists(public_path('images/educational/'.$slug.'.png'));
        $this->assertFileExists(resource_path('content/educational/'.$slug.'.md'));
        $this->assertFileExists(resource_path('content/educational/images/'.$slug.'.png'));

        $markdown = (string) file_get_contents(resource_path('content/educational/'.$slug.'.md'));
        $this->assertStringNotContainsString('<!--', $markdown);
        $this->assertStringNotContainsString('/workspace', $markdown);
        $this->assertDoesNotMatchRegularExpression('/\A---\n/', $markdown);
        $this->assertDoesNotMatchRegularExpression('/^# [^#]/m', $markdown);
        $this->assertStringContainsString('## FAQ', $markdown);
        $this->assertStringContainsString('/encyclopedia/retatrutide', $markdown);
        $this->assertStringContainsString('/compare/retatrutide-vs-tirzepatide', $markdown);
        $this->assertStringContainsString('/guides/peptide-legality-fda-ruo-compounding', $markdown);
        $words = $this->renderedWordCount($markdown);
        $this->assertSame(4717, $words);
        $this->assertSame(((int) ceil($words / 230)).' Min Read', $blog->read_time);
        $this->assertStringContainsString('/blog/retatrutide-testing-coa-limits', $markdown);

        $this->assertStringNotContainsString('<!--', (string) $blog->content);
        $this->assertStringNotContainsString('/workspace', (string) $blog->content);
        $this->assertStringNotContainsString('/workspace', (string) $blog->description);
        $this->assertStringNotContainsString('/workspace', (string) $blog->image);
        $this->assertStringNotContainsString('CMS paste', (string) $blog->content);
        $this->assertStringNotContainsString('CHANGES', (string) $blog->content);
        $this->assertStringNotContainsString('Note for Meta Optimizer', (string) $blog->content);

        $plain = html_entity_decode(strip_tags((string) $blog->content), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $faq = $blog->seo_schema[0] ?? null;
        $this->assertSame('FAQPage', $faq['@type'] ?? null);
        $this->assertSame('https://schema.org', $faq['@context'] ?? null);
        $this->assertSame('https://peptidemap.com/blog/retatrutide-side-effects-trial-data#faq', $faq['@id'] ?? null);
        $this->assertCount(7, $faq['mainEntity'] ?? []);
        foreach ($faq['mainEntity'] as $entity) {
            $this->assertStringContainsString($entity['name'], $plain);
            $this->assertSame(
                $entity['acceptedAnswer']['text'],
                $this->visibleFaqAnswer($plain, $entity['name'])
            );
        }
        $this->assertSame(
            'Gastrointestinal events: nausea, diarrhoea, vomiting, constipation and decreased appetite. In both phase 2 papers they were dose-related and mostly mild to moderate, and the obesity paper says they occurred mainly during dose escalation. In the TRIUMPH-2 paper, diarrhoea was reported in 27% to 34% of the retatrutide arms vs 13% with placebo, and nausea in 14% to 28% vs 8%.',
            $faq['mainEntity'][0]['acceptedAnswer']['text'] ?? null
        );
        $this->assertSame(
            'Not reliably. The trials differ in population, duration, dose escalation and how events were defined and counted. This article reports results within each trial only and does not rank retatrutide against other drugs.',
            $faq['mainEntity'][6]['acceptedAnswer']['text'] ?? null
        );

        $id = $blog->id;
        $before = Blog::count();
        EducationalContentPublisher::sync();
        $this->assertSame($before, Blog::count());
        $this->assertSame(1, Blog::where('slug', $slug)->count());
        $again = Blog::where('slug', $slug)->firstOrFail();
        $this->assertSame($id, $again->id);
        $this->assertSame($cover, $again->image);
        $this->assertSame('2026-10-19', $again->published_at->toDateString());
        $this->assertFalse((bool) $again->is_featured);

        $page = $this->get('/blog/'.$slug);
        $page->assertOk();
        $page->assertSee($h1, false);
        $page->assertSee($seoTitle, false);
        $page->assertSee('https://peptidemap.com/blog/retatrutide-side-effects-trial-data#faq', false);
        $page->assertSee('https://peptidemap.com/blog/retatrutide-side-effects-trial-data', false);
        $page->assertSee($cover, false);
        $page->assertSee('What were the most common side effects in the retatrutide trials?', false);
        $page->assertSee('Can these trials be compared with trials of other drugs?', false);
        $page->assertSee('21 Min Read', false);
        $page->assertDontSee('/workspace', false);
        $page->assertDontSee('CMS paste', false);
        $page->assertDontSee('CHANGES', false);
        $page->assertInertia(fn ($inertia) => $inertia
            ->where('blog.slug', $slug)
            ->where('blog.title', $h1)
            ->where('blog.image', $cover)
            ->where('blog.readTime', '21 Min Read')
            ->where('blog.content', function ($html) {
                return is_string($html)
                    && ! str_contains($html, '<!--')
                    && ! str_contains($html, '/workspace')
                    && str_contains($html, 'How to read the numbers on this page')
                    && str_contains($html, '54 mg/dL');
            })
        );

        $schema = json_encode($faq, JSON_UNESCAPED_SLASHES);
        $this->assertIsString($schema);
        $page->assertSee($schema, false);

        $this->get('/sitemap.xml')->assertOk()
            ->assertSee('https://peptidemap.com/blog/retatrutide-side-effects-trial-data', false);
    }

    public function test_mots_c_vs_nad_publishes_once_with_cover_and_matching_faq(): void
    {
        $slug = 'mots-c-vs-nad';
        $cover = '/images/educational/'.$slug.'.png';
        $h1 = 'MOTS-c vs NAD+: A Mitochondrial Peptide and a Coenzyme, Compared on the Evidence';
        $seoTitle = 'MOTS-c vs NAD+: Evidence, Mechanisms and FDA Status';
        $seoDescription = 'MOTS-c has animal data and no published human trials; NAD+ precursors have RCTs with mostly null outcomes. Mechanisms, evidence grades and FDA status.';
        $ogTitle = 'MOTS-c vs NAD+: What Human and Animal Studies Show';
        $ogDescription = 'A mitochondrial peptide vs a coenzyme: graded evidence, NR and NMN trials including NOPARK, and dated FDA Category 1 and 2 compounding status.';

        $catalog = (new \ReflectionMethod(EducationalContentPublisher::class, 'catalog'))->invoke(null);
        $entry = collect($catalog)->firstWhere('slug', $slug);
        $this->assertIsArray($entry);
        $this->assertSame('mots-c-vs-nad.md', $entry['file']);
        $this->assertSame('mots-c-vs-nad.png', $entry['image_file']);
        $this->assertSame('20 Min Read', $entry['read_time']);
        $this->assertCount(8, $entry['faq']['mainEntity'] ?? []);

        $this->assertSame(1, Blog::where('slug', $slug)->count());
        $blog = Blog::where('slug', $slug)->firstOrFail();
        $this->assertSame($h1, $blog->title);
        $this->assertSame($entry['lede'], $blog->description);
        $this->assertSame($seoTitle, $blog->seo_page_title);
        $this->assertSame($seoDescription, $blog->seo_description);
        $this->assertSame(51, strlen($seoTitle));
        $this->assertSame($ogTitle, $blog->seo_og_title);
        $this->assertSame(50, strlen($ogTitle));
        $this->assertSame($ogDescription, $blog->seo_og_description);
        $this->assertSame($cover, $blog->image);
        $this->assertSame('https://peptidemap.com'.$cover, $blog->seo_og_image);
        $this->assertSame('2026-10-19', $blog->published_at->toDateString());
        $this->assertSame('Research', $blog->blog_type);
        $this->assertSame('20 Min Read', $blog->read_time);
        $this->assertSame('Peptidemap', $blog->author_name);
        $this->assertFalse((bool) $blog->is_featured);
        $this->assertSame('published', $blog->status);
        $this->assertNull($blog->introduction);
        $this->assertNull($blog->detailed_analysis);
        $this->assertNull($blog->conclusion);
        $this->assertSame(
            ['MOTS-c', 'NAD+', 'Nicotinamide Riboside', 'NMN', 'Mitochondrial-Derived Peptides', 'FDA compounding', 'Category 2'],
            $blog->tags
        );
        $this->assertSame($entry['key_points'], $blog->key_points);
        $this->assertSame($entry['faq'], $blog->seo_schema[0] ?? null);
        $this->assertFileExists(public_path('images/educational/'.$slug.'.png'));
        $this->assertFileExists(resource_path('content/educational/'.$slug.'.md'));
        $this->assertFileExists(resource_path('content/educational/images/'.$slug.'.png'));

        $markdown = (string) file_get_contents(resource_path('content/educational/'.$slug.'.md'));
        $this->assertStringNotContainsString('<!--', $markdown);
        $this->assertStringNotContainsString('/workspace', $markdown);
        $this->assertDoesNotMatchRegularExpression('/\A---\n/', $markdown);
        $this->assertDoesNotMatchRegularExpression('/^# [^#]/m', $markdown);
        $this->assertStringContainsString('## FAQ', $markdown);
        $this->assertStringContainsString('/encyclopedia/mots-c', $markdown);
        $this->assertStringContainsString('/encyclopedia/nad', $markdown);
        $this->assertStringContainsString('/compare/mots-c-vs-nad', $markdown);
        $this->assertStringContainsString('/guides/peptide-legality-fda-ruo-compounding', $markdown);
        foreach (EducationalContentPublisher::COMPETITOR_HOSTS as $host) {
            $this->assertStringNotContainsString($host, $markdown);
        }

        $this->assertStringNotContainsString('<!--', (string) $blog->content);
        $this->assertStringNotContainsString('/workspace', (string) $blog->content);
        $this->assertStringNotContainsString('<h1', (string) $blog->content);
        $this->assertDoesNotMatchRegularExpression('/\A---\n/', (string) $blog->content);
        $this->assertStringNotContainsString('/workspace', (string) $blog->description);
        $this->assertStringNotContainsString('/workspace', (string) $blog->image);
        $this->assertStringNotContainsString('CMS paste', (string) $blog->content);
        $this->assertStringNotContainsString('CHANGES', (string) $blog->content);
        $this->assertStringNotContainsString('Note for Meta Optimizer', (string) $blog->content);
        foreach (EducationalContentPublisher::COMPETITOR_HOSTS as $host) {
            $this->assertStringNotContainsString($host, (string) $blog->content);
        }

        $plain = html_entity_decode(strip_tags((string) $blog->content), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $faq = $blog->seo_schema[0] ?? null;
        $this->assertSame('FAQPage', $faq['@type'] ?? null);
        $this->assertSame('https://schema.org', $faq['@context'] ?? null);
        $this->assertSame('https://peptidemap.com/blog/mots-c-vs-nad#faq', $faq['@id'] ?? null);
        $this->assertCount(8, $faq['mainEntity'] ?? []);
        $this->assertSame($entry['faq'], $faq);
        foreach ($faq['mainEntity'] as $entity) {
            $this->assertStringContainsString($entity['name'], $plain);
            $this->assertSame(
                $entity['acceptedAnswer']['text'],
                $this->visibleFaqAnswer($plain, $entity['name'])
            );
        }
        $this->assertSame(
            'No. NAD+ (nicotinamide adenine dinucleotide) is a coenzyme made from vitamin B3 forms and tryptophan, used by hundreds of enzymes in every cell. MOTS-c is a 16-amino-acid peptide encoded in mitochondrial DNA. They are often listed together, but they are different kinds of molecule.',
            $faq['mainEntity'][0]['acceptedAnswer']['text'] ?? null
        );
        $this->assertSame(
            'No. A research-use-only label is not a compounding pathway, a dietary supplement status or an FDA approval. Research-labelled vials are not the NR or NMN products used in most human trials. This article is educational and is not medical advice.',
            $faq['mainEntity'][7]['acceptedAnswer']['text'] ?? null
        );

        $id = $blog->id;
        $before = Blog::count();
        EducationalContentPublisher::sync();
        $this->assertSame($before, Blog::count());
        $this->assertSame(1, Blog::where('slug', $slug)->count());
        $again = Blog::where('slug', $slug)->firstOrFail();
        $this->assertSame($id, $again->id);
        $this->assertSame($cover, $again->image);
        $this->assertSame('2026-10-19', $again->published_at->toDateString());
        $this->assertFalse((bool) $again->is_featured);

        $page = $this->get('/blog/'.$slug);
        $page->assertOk();
        $page->assertSee($h1, false);
        $page->assertSee($seoTitle, false);
        $page->assertSee('https://peptidemap.com/blog/mots-c-vs-nad#faq', false);
        $page->assertSee('https://peptidemap.com/blog/mots-c-vs-nad', false);
        $page->assertSee($cover, false);
        $page->assertSee('Is NAD+ a peptide like MOTS-c?', false);
        $page->assertSee('Is research-labelled MOTS-c or NAD+ the same as a compounded or approved product?', false);
        $page->assertSee('20 Min Read', false);
        $page->assertDontSee('/workspace', false);
        $page->assertDontSee('CMS paste', false);
        $page->assertDontSee('CHANGES', false);
        foreach (EducationalContentPublisher::COMPETITOR_HOSTS as $host) {
            $page->assertDontSee($host, false);
        }
        $page->assertInertia(fn ($inertia) => $inertia
            ->where('blog.slug', $slug)
            ->where('blog.title', $h1)
            ->where('blog.image', $cover)
            ->where('blog.readTime', '20 Min Read')
            ->where('blog.content', function ($html) {
                return is_string($html)
                    && ! str_contains($html, '<!--')
                    && ! str_contains($html, '/workspace')
                    && ! str_contains($html, '<h1')
                    && ! str_starts_with($html, "---\n")
                    && str_contains($html, 'How the evidence is graded here')
                    && str_contains($html, 'NCT07505745')
                    && ! str_contains($html, 'formblends.com')
                    && ! str_contains($html, 'peptides.so')
                    && ! str_contains($html, 'peptidemethods.com')
                    && ! str_contains($html, 'kinetixatx.com');
            })
        );

        $schema = json_encode($faq, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $this->assertIsString($schema);
        $page->assertSee($schema, false);

        $this->get('/sitemap.xml')->assertOk()
            ->assertSee('https://peptidemap.com/blog/mots-c-vs-nad', false);
    }

    public function test_ipamorelin_vs_sermorelin_publishes_once_with_cover_and_matching_faq(): void
    {
        $slug = 'ipamorelin-vs-sermorelin';
        $cover = '/images/educational/'.$slug.'.png';
        $h1 = 'Ipamorelin vs Sermorelin: Receptors, Evidence and FDA Status';
        $seoTitle = 'Ipamorelin vs Sermorelin: Mechanism, Evidence, FDA Status';
        $seoDescription = 'Sermorelin is a GHRH(1-29) analogue once approved as GEREF; ipamorelin is a ghrelin-receptor agonist never approved. Trials and FDA status compared.';
        $ogTitle = 'Ipamorelin vs Sermorelin: Mechanism, Evidence, FDA Status';
        $ogDescription = 'GHRH receptor vs ghrelin receptor: GEREF approval and 2009 withdrawal, ipamorelin ileus trials and PCAC votes, and the evidence grades for each.';

        $catalog = (new \ReflectionMethod(EducationalContentPublisher::class, 'catalog'))->invoke(null);
        $entry = collect($catalog)->firstWhere('slug', $slug);
        $this->assertIsArray($entry);
        $this->assertSame('ipamorelin-vs-sermorelin.md', $entry['file']);
        $this->assertSame('ipamorelin-vs-sermorelin.png', $entry['image_file']);
        $this->assertSame('20 Min Read', $entry['read_time']);
        $this->assertCount(8, $entry['faq']['mainEntity'] ?? []);

        $this->assertSame(1, Blog::where('slug', $slug)->count());
        $blog = Blog::where('slug', $slug)->firstOrFail();
        $this->assertSame($h1, $blog->title);
        $this->assertSame(60, strlen($h1));
        $this->assertSame($entry['lede'], $blog->description);
        $this->assertSame($seoTitle, $blog->seo_page_title);
        $this->assertSame($seoDescription, $blog->seo_description);
        $this->assertSame(57, strlen($seoTitle));
        $this->assertSame(148, strlen($seoDescription));
        $this->assertSame($ogTitle, $blog->seo_og_title);
        $this->assertSame(57, strlen($ogTitle));
        $this->assertSame($ogDescription, $blog->seo_og_description);
        $this->assertSame(144, strlen($ogDescription));
        $this->assertSame($cover, $blog->image);
        $this->assertSame('https://peptidemap.com'.$cover, $blog->seo_og_image);
        $this->assertSame('2026-10-19', $blog->published_at->toDateString());
        $this->assertSame('Research', $blog->blog_type);
        $this->assertSame('20 Min Read', $blog->read_time);
        $this->assertSame('Peptidemap', $blog->author_name);
        $this->assertFalse((bool) $blog->is_featured);
        $this->assertSame('published', $blog->status);
        $this->assertNull($blog->introduction);
        $this->assertNull($blog->detailed_analysis);
        $this->assertNull($blog->conclusion);
        $this->assertSame(
            ['Ipamorelin', 'Sermorelin', 'GEREF', 'GHRH', 'Ghrelin receptor', 'Compounding'],
            $blog->tags
        );
        $this->assertSame($entry['key_points'], $blog->key_points);
        $this->assertSame($entry['faq'], $blog->seo_schema[0] ?? null);
        $this->assertFileExists(public_path('images/educational/'.$slug.'.png'));
        $this->assertFileExists(resource_path('content/educational/'.$slug.'.md'));
        $this->assertFileExists(resource_path('content/educational/images/'.$slug.'.png'));

        $markdown = (string) file_get_contents(resource_path('content/educational/'.$slug.'.md'));
        $this->assertStringNotContainsString('<!--', $markdown);
        $this->assertStringNotContainsString('/workspace', $markdown);
        $this->assertDoesNotMatchRegularExpression('/\A---\n/', $markdown);
        $this->assertDoesNotMatchRegularExpression('/^# [^#]/m', $markdown);
        $this->assertStringContainsString('## FAQ', $markdown);
        $this->assertStringContainsString('/encyclopedia/Ipamorelin', $markdown);
        $this->assertStringContainsString('/encyclopedia/Sermorelin', $markdown);
        $this->assertStringContainsString('/compare/ipamorelin-vs-sermorelin', $markdown);
        $this->assertStringContainsString('/guides/peptide-legality-fda-ruo-compounding', $markdown);
        $this->assertStringContainsString('/blog/tesamorelin-vs-sermorelin', $markdown);
        $this->assertStringContainsString('/blog/cjc-1295-dac-vs-no-dac', $markdown);
        foreach (EducationalContentPublisher::COMPETITOR_HOSTS as $host) {
            $this->assertStringNotContainsString($host, $markdown);
        }

        $this->assertStringNotContainsString('<!--', (string) $blog->content);
        $this->assertStringNotContainsString('/workspace', (string) $blog->content);
        $this->assertStringNotContainsString('<h1', (string) $blog->content);
        $this->assertDoesNotMatchRegularExpression('/\A---\n/', (string) $blog->content);
        $this->assertStringNotContainsString('/workspace', (string) $blog->description);
        $this->assertStringNotContainsString('/workspace', (string) $blog->image);
        $this->assertStringNotContainsString('CMS paste', (string) $blog->content);
        $this->assertStringNotContainsString('CHANGES', (string) $blog->content);
        $this->assertStringNotContainsString('Note for Meta Optimizer', (string) $blog->content);
        foreach (EducationalContentPublisher::COMPETITOR_HOSTS as $host) {
            $this->assertStringNotContainsString($host, (string) $blog->content);
        }

        $plain = html_entity_decode(strip_tags((string) $blog->content), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $faq = $blog->seo_schema[0] ?? null;
        $this->assertSame('FAQPage', $faq['@type'] ?? null);
        $this->assertSame('https://schema.org', $faq['@context'] ?? null);
        $this->assertSame('https://peptidemap.com/blog/ipamorelin-vs-sermorelin#faq', $faq['@id'] ?? null);
        $this->assertCount(8, $faq['mainEntity'] ?? []);
        $this->assertSame($entry['faq'], $faq);
        foreach ($faq['mainEntity'] as $entity) {
            $this->assertStringContainsString($entity['name'], $plain);
            $this->assertSame(
                $entity['acceptedAnswer']['text'],
                $this->visibleFaqAnswer($plain, $entity['name'])
            );
        }
        $this->assertSame(
            'No. Sermorelin is GHRH(1-29)-amide, the first 29 amino acids of human growth hormone-releasing hormone, and it acts at the GHRH receptor. Ipamorelin is a synthetic five-residue peptide that acts at the ghrelin receptor, GHS-R1a. Both lead to growth hormone release from the pituitary, but through different receptors.',
            $faq['mainEntity'][0]['acceptedAnswer']['text'] ?? null
        );
        $this->assertSame(
            'No. GEREF was a specific FDA-approved finished product, now discontinued, and the ipamorelin trial material was a sponsor\'s investigational drug used under a protocol. A research-use-only vial is neither, and none of the data on this page describe its identity, purity or sterility.',
            $faq['mainEntity'][7]['acceptedAnswer']['text'] ?? null
        );

        $id = $blog->id;
        $before = Blog::count();
        EducationalContentPublisher::sync();
        $this->assertSame($before, Blog::count());
        $this->assertSame(1, Blog::where('slug', $slug)->count());
        $again = Blog::where('slug', $slug)->firstOrFail();
        $this->assertSame($id, $again->id);
        $this->assertSame($cover, $again->image);
        $this->assertSame('2026-10-19', $again->published_at->toDateString());
        $this->assertFalse((bool) $again->is_featured);

        $page = $this->get('/blog/'.$slug);
        $page->assertOk();
        $page->assertSee($h1, false);
        $page->assertSee($seoTitle, false);
        $page->assertSee('https://peptidemap.com/blog/ipamorelin-vs-sermorelin#faq', false);
        $page->assertSee('https://peptidemap.com/blog/ipamorelin-vs-sermorelin', false);
        $page->assertSee($cover, false);
        $page->assertSee('Are ipamorelin and sermorelin the same kind of peptide?', false);
        $page->assertSee('Is a research-use-only vial the same as GEREF or a trial drug?', false);
        $page->assertSee('20 Min Read', false);
        $page->assertDontSee('/workspace', false);
        $page->assertDontSee('CMS paste', false);
        $page->assertDontSee('CHANGES', false);
        foreach (EducationalContentPublisher::COMPETITOR_HOSTS as $host) {
            $page->assertDontSee($host, false);
        }
        $page->assertInertia(fn ($inertia) => $inertia
            ->where('blog.slug', $slug)
            ->where('blog.title', $h1)
            ->where('blog.image', $cover)
            ->where('blog.readTime', '20 Min Read')
            ->where('blog.content', function ($html) {
                return is_string($html)
                    && ! str_contains($html, '<!--')
                    && ! str_contains($html, '/workspace')
                    && ! str_contains($html, '<h1')
                    && ! str_starts_with($html, "---\n")
                    && str_contains($html, 'How to read this page')
                    && str_contains($html, 'NCT00672074')
                    && str_contains($html, 'NCT01280344')
                    && ! str_contains($html, 'formblends.com')
                    && ! str_contains($html, 'peptides.so')
                    && ! str_contains($html, 'peptidemethods.com')
                    && ! str_contains($html, 'kinetixatx.com');
            })
        );

        $schema = json_encode($faq, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $this->assertIsString($schema);
        $page->assertSee($schema, false);

        $this->get('/sitemap.xml')->assertOk()
            ->assertSee('https://peptidemap.com/blog/ipamorelin-vs-sermorelin', false);
    }

    public function test_retatrutide_vs_semaglutide_publishes_once_with_cover_and_matching_faq(): void
    {
        $slug = 'retatrutide-vs-semaglutide';
        $cover = '/images/educational/'.$slug.'.png';
        $h1 = 'Retatrutide vs Semaglutide: Mechanism, Trial Data and Regulatory Status';
        $seoTitle = 'Retatrutide vs Semaglutide: Trials, Side Effects, FDA Status';
        $seoDescription = 'Retatrutide vs semaglutide: triple vs single receptor agonist, TRIUMPH and STEP results by estimand, side effects as reported, and FDA status.';
        $ogTitle = 'Retatrutide vs Semaglutide: Trials, Side Effects, FDA Status';
        $ogDescription = 'TRANSCEND-T2D-2 topline is company-reported as of 28 Oct 2026 and not yet peer-reviewed. Mechanism, trial data, side effects and FDA status.';

        $catalog = (new \ReflectionMethod(EducationalContentPublisher::class, 'catalog'))->invoke(null);
        $entry = collect($catalog)->firstWhere('slug', $slug);
        $this->assertIsArray($entry);
        $this->assertSame('retatrutide-vs-semaglutide.md', $entry['file']);
        $this->assertSame('retatrutide-vs-semaglutide.png', $entry['image_file']);
        $this->assertSame('22 Min Read', $entry['read_time']);
        $this->assertCount(8, $entry['faq']['mainEntity'] ?? []);
        $this->assertSame('https://peptidemap.com/blog/retatrutide-vs-semaglutide#faq', $entry['faq']['@id'] ?? null);

        $this->assertSame(1, Blog::where('slug', $slug)->count());
        $blog = Blog::where('slug', $slug)->firstOrFail();
        $this->assertSame($h1, $blog->title);
        $this->assertSame(71, strlen($h1));
        $this->assertSame($entry['lede'], $blog->description);
        $this->assertSame(421, strlen($blog->description));
        $this->assertSame($seoTitle, $blog->seo_page_title);
        $this->assertSame($seoDescription, $blog->seo_description);
        $this->assertSame(60, strlen($seoTitle));
        $this->assertSame(142, strlen($seoDescription));
        $this->assertSame($ogTitle, $blog->seo_og_title);
        $this->assertSame(60, strlen($ogTitle));
        $this->assertSame($ogDescription, $blog->seo_og_description);
        $this->assertSame(140, strlen($ogDescription));
        $this->assertSame($cover, $blog->image);
        $this->assertSame('https://peptidemap.com'.$cover, $blog->seo_og_image);
        $this->assertSame('2026-10-19', $blog->published_at->toDateString());
        $this->assertSame('Research', $blog->blog_type);
        $this->assertSame('22 Min Read', $blog->read_time);
        $this->assertSame('Peptidemap', $blog->author_name);
        $this->assertFalse((bool) $blog->is_featured);
        $this->assertSame('published', $blog->status);
        $this->assertNull($blog->introduction);
        $this->assertNull($blog->detailed_analysis);
        $this->assertNull($blog->conclusion);
        $this->assertSame(
            ['Retatrutide', 'Semaglutide', 'Wegovy', 'Ozempic', 'TRIUMPH', 'Estimands'],
            $blog->tags
        );
        $this->assertSame($entry['key_points'], $blog->key_points);
        $this->assertSame($entry['faq'], $blog->seo_schema[0] ?? null);
        $this->assertFileExists(public_path('images/educational/'.$slug.'.png'));
        $this->assertFileExists(resource_path('content/educational/'.$slug.'.md'));
        $this->assertFileExists(resource_path('content/educational/images/'.$slug.'.png'));

        $markdown = (string) file_get_contents(resource_path('content/educational/'.$slug.'.md'));
        $words = $this->renderedWordCount($markdown);
        $this->assertSame(4990, $words);
        $this->assertSame(((int) ceil($words / 230)).' Min Read', $blog->read_time);
        $this->assertStringNotContainsString('<!--', $markdown);
        $this->assertStringNotContainsString('/workspace', $markdown);
        $this->assertDoesNotMatchRegularExpression('/\A---\n/', $markdown);
        $this->assertDoesNotMatchRegularExpression('/^# [^#]/m', $markdown);
        $this->assertStringContainsString('## FAQ', $markdown);
        $this->assertStringContainsString('/encyclopedia/retatrutide', $markdown);
        $this->assertStringContainsString('/encyclopedia/semaglutide', $markdown);
        $this->assertStringContainsString('/compare/retatrutide-vs-semaglutide', $markdown);
        $this->assertStringContainsString('/compare/retatrutide-vs-tirzepatide', $markdown);
        $this->assertStringContainsString('/guides/peptide-legality-fda-ruo-compounding', $markdown);
        $this->assertStringContainsString('/blog/retatrutide-side-effects-trial-data', $markdown);
        $this->assertStringContainsString('/blog/orforglipron-vs-oral-semaglutide', $markdown);
        foreach (EducationalContentPublisher::COMPETITOR_HOSTS as $host) {
            $this->assertStringNotContainsString($host, $markdown);
        }

        $this->assertStringNotContainsString('<!--', (string) $blog->content);
        $this->assertStringNotContainsString('/workspace', (string) $blog->content);
        $this->assertStringNotContainsString('<h1', (string) $blog->content);
        $this->assertDoesNotMatchRegularExpression('/\A---\n/', (string) $blog->content);
        $this->assertStringNotContainsString('/workspace', (string) $blog->description);
        $this->assertStringNotContainsString('/workspace', (string) $blog->image);
        $this->assertStringNotContainsString('CMS paste', (string) $blog->content);
        $this->assertStringNotContainsString('CHANGES', (string) $blog->content);
        $this->assertStringNotContainsString('Note for Meta Optimizer', (string) $blog->content);
        foreach (EducationalContentPublisher::COMPETITOR_HOSTS as $host) {
            $this->assertStringNotContainsString($host, (string) $blog->content);
        }

        $plain = html_entity_decode(strip_tags((string) $blog->content), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $faq = $blog->seo_schema[0] ?? null;
        $this->assertSame('FAQPage', $faq['@type'] ?? null);
        $this->assertSame('https://schema.org', $faq['@context'] ?? null);
        $this->assertSame('https://peptidemap.com/blog/retatrutide-vs-semaglutide#faq', $faq['@id'] ?? null);
        $this->assertCount(8, $faq['mainEntity'] ?? []);
        $this->assertSame($entry['faq'], $faq);
        foreach ($faq['mainEntity'] as $entity) {
            $this->assertStringContainsString($entity['name'], $plain);
            $this->assertSame(
                $entity['acceptedAnswer']['text'],
                $this->visibleFaqAnswer($plain, $entity['name'])
            );
        }
        $this->assertSame(
            'Yes, in one trial, but so far only in a company announcement. On 28 Oct 2026, Eli Lilly reported topline results from TRANSCEND-T2D-2, an open-label Phase 3 trial comparing two retatrutide dose arms with once-weekly semaglutide (Ozempic) in adults with type 2 diabetes on metformin [company-reported]. The primary endpoint was noninferiority on A1C change at 80 weeks for the higher retatrutide dose arm versus semaglutide, and Lilly said the trial met it [company-reported]. The results have not been peer-reviewed or fully published, and they apply only to that population. Lilly\'s released figures, with their limits, are in the evidence note on this page. Retatrutide is not approved.',
            $faq['mainEntity'][0]['acceptedAnswer']['text'] ?? null
        );
        $this->assertSame(
            'No. Products sold online as research-use-only retatrutide or semaglutide are not the material used in these trials and are not FDA-approved products. The FDA says retatrutide cannot be used in compounding and has warned companies selling GLP-1 drugs falsely labelled for research purposes. This article is educational and is not medical advice.',
            $faq['mainEntity'][7]['acceptedAnswer']['text'] ?? null
        );

        $id = $blog->id;
        $before = Blog::count();
        EducationalContentPublisher::sync();
        $this->assertSame($before, Blog::count());
        $this->assertSame(1, Blog::where('slug', $slug)->count());
        $again = Blog::where('slug', $slug)->firstOrFail();
        $this->assertSame($id, $again->id);
        $this->assertSame($cover, $again->image);
        $this->assertSame('2026-10-19', $again->published_at->toDateString());
        $this->assertFalse((bool) $again->is_featured);

        $page = $this->get('/blog/'.$slug);
        $page->assertOk();
        $page->assertSee($h1, false);
        $page->assertSee($seoTitle, false);
        $page->assertSee('https://peptidemap.com/blog/retatrutide-vs-semaglutide#faq', false);
        $page->assertSee('https://peptidemap.com/blog/retatrutide-vs-semaglutide', false);
        $page->assertSee($cover, false);
        $page->assertSee('Has retatrutide been compared head to head with semaglutide?', false);
        $page->assertSee('Is research-labelled retatrutide or semaglutide the same as the trial drugs?', false);
        $page->assertSee('22 Min Read', false);
        $page->assertDontSee('/workspace', false);
        $page->assertDontSee('CMS paste', false);
        $page->assertDontSee('CHANGES', false);
        foreach (EducationalContentPublisher::COMPETITOR_HOSTS as $host) {
            $page->assertDontSee($host, false);
        }
        $page->assertInertia(fn ($inertia) => $inertia
            ->where('blog.slug', $slug)
            ->where('blog.title', $h1)
            ->where('blog.image', $cover)
            ->where('blog.readTime', '22 Min Read')
            ->where('blog.content', function ($html) {
                return is_string($html)
                    && ! str_contains($html, '<!--')
                    && ! str_contains($html, '/workspace')
                    && ! str_contains($html, '<h1')
                    && ! str_starts_with($html, "---\n")
                    && str_contains($html, 'Why these tables are not a ranking')
                    && str_contains($html, 'NCT06260722')
                    && str_contains($html, 'NDA 215256/S-031')
                    && ! str_contains($html, 'formblends.com')
                    && ! str_contains($html, 'peptides.so')
                    && ! str_contains($html, 'peptidemethods.com')
                    && ! str_contains($html, 'kinetixatx.com');
            })
        );

        $schema = json_encode($faq, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $this->assertIsString($schema);
        $page->assertSee($schema, false);

        $this->get('/sitemap.xml')->assertOk()
            ->assertSee('https://peptidemap.com/blog/retatrutide-vs-semaglutide', false);
    }

    public function test_selank_vs_semax_publishes_once_with_cover_and_matching_faq(): void
    {
        $slug = 'selank-vs-semax';
        $cover = '/images/educational/'.$slug.'.png';
        $h1 = 'Selank vs Semax: Structure, Evidence and FDA Status';
        $seoTitle = 'Selank vs Semax: Structure, Evidence and FDA Status';
        $seoDescription = 'Selank is a tuftsin analogue, Semax an ACTH(4-10) analogue. Sequences, PubChem IDs, evidence tiers and dated FDA compounding status, from primary sources.';
        $ogTitle = 'Selank vs Semax: Two Russian Heptapeptides Compared';
        $ogDescription = 'Same Pro-Gly-Pro tail, different parents: small Russian studies, the one head-to-head imaging study, and FDA\'s 2023-2026 actions on Semax and Selank.';

        $catalog = (new \ReflectionMethod(EducationalContentPublisher::class, 'catalog'))->invoke(null);
        $entry = collect($catalog)->firstWhere('slug', $slug);
        $this->assertIsArray($entry);
        $this->assertSame('selank-vs-semax.md', $entry['file']);
        $this->assertSame('selank-vs-semax.png', $entry['image_file']);
        $this->assertCount(8, $entry['faq']['mainEntity'] ?? []);
        $this->assertSame('https://peptidemap.com/blog/selank-vs-semax#faq', $entry['faq']['@id'] ?? null);
        $this->assertLessThanOrEqual(60, strlen($h1));
        $this->assertLessThanOrEqual(60, strlen($seoTitle));
        $this->assertLessThanOrEqual(60, strlen($ogTitle));
        $this->assertLessThanOrEqual(155, strlen($seoDescription));
        $this->assertLessThanOrEqual(155, strlen($ogDescription));

        $this->assertSame(1, Blog::where('slug', $slug)->count());
        $blog = Blog::where('slug', $slug)->firstOrFail();
        $this->assertSame($h1, $blog->title);
        $this->assertSame(51, strlen($h1));
        $this->assertSame($entry['lede'], $blog->description);
        $this->assertSame(254, strlen($blog->description));
        $this->assertSame($seoTitle, $blog->seo_page_title);
        $this->assertSame($seoDescription, $blog->seo_description);
        $this->assertSame(51, strlen($seoTitle));
        $this->assertSame(154, strlen($seoDescription));
        $this->assertSame($ogTitle, $blog->seo_og_title);
        $this->assertSame(51, strlen($ogTitle));
        $this->assertSame($ogDescription, $blog->seo_og_description);
        $this->assertSame(149, strlen($ogDescription));
        $this->assertSame($cover, $blog->image);
        $this->assertSame('https://peptidemap.com'.$cover, $blog->seo_og_image);
        $this->assertSame('2026-10-19', $blog->published_at->toDateString());
        $this->assertSame('Research', $blog->blog_type);
        $this->assertSame('Peptidemap', $blog->author_name);
        $this->assertFalse((bool) $blog->is_featured);
        $this->assertSame('published', $blog->status);
        $this->assertNull($blog->introduction);
        $this->assertNull($blog->detailed_analysis);
        $this->assertNull($blog->conclusion);
        $this->assertSame(
            ['Selank', 'Semax', 'Tuftsin', 'ACTH(4-10)', 'Russian peptides', 'FDA compounding', 'Category 2'],
            $blog->tags
        );
        $this->assertNotContains('Nootropic peptides', $blog->tags);
        $this->assertSame($entry['key_points'], $blog->key_points);
        $this->assertSame($entry['faq'], $blog->seo_schema[0] ?? null);
        $this->assertFileExists(public_path('images/educational/'.$slug.'.png'));
        $this->assertFileExists(resource_path('content/educational/'.$slug.'.md'));
        $this->assertFileExists(resource_path('content/educational/images/'.$slug.'.png'));

        $markdown = (string) file_get_contents(resource_path('content/educational/'.$slug.'.md'));
        $words = $this->renderedWordCount($markdown);
        $this->assertSame(4678, $words);
        $this->assertSame(((int) ceil($words / 230)).' Min Read', $entry['read_time']);
        $this->assertSame('21 Min Read', $entry['read_time']);
        $this->assertSame('21 Min Read', $blog->read_time);
        $this->assertStringNotContainsString('<!--', $markdown);
        $this->assertStringNotContainsString('/workspace', $markdown);
        $this->assertDoesNotMatchRegularExpression('/\A---\n/', $markdown);
        $this->assertDoesNotMatchRegularExpression('/^# [^#]/m', $markdown);
        $this->assertStringContainsString('## FAQ', $markdown);
        $this->assertStringContainsString('/encyclopedia/selank', $markdown);
        $this->assertStringContainsString('/encyclopedia/Semax', $markdown);
        $this->assertStringContainsString('/compare/selank-vs-semax', $markdown);
        $this->assertStringContainsString('/compare/selanksemax', $markdown);
        $this->assertStringContainsString('/guides/peptide-legality-fda-ruo-compounding', $markdown);
        $this->assertStringContainsString('/blog/mots-c-vs-nad', $markdown);
        $this->assertStringContainsString('/blog/how-to-verify-a-peptide-vendor-certificate-of-analysis', $markdown);
        $this->assertStringNotContainsString('Renke', $markdown);
        $this->assertStringNotContainsString('with a narrow majority vote', $markdown);
        foreach (EducationalContentPublisher::COMPETITOR_HOSTS as $host) {
            $this->assertStringNotContainsString($host, $markdown);
        }

        $this->assertStringNotContainsString('<!--', (string) $blog->content);
        $this->assertStringNotContainsString('/workspace', (string) $blog->content);
        $this->assertStringNotContainsString('<h1', (string) $blog->content);
        $this->assertDoesNotMatchRegularExpression('/\A---\n/', (string) $blog->content);
        $this->assertStringNotContainsString('/workspace', (string) $blog->description);
        $this->assertStringNotContainsString('/workspace', (string) $blog->image);
        $this->assertStringNotContainsString('CMS paste', (string) $blog->content);
        $this->assertStringNotContainsString('CHANGES', (string) $blog->content);
        $this->assertStringNotContainsString('Note for Meta Optimizer', (string) $blog->content);
        foreach (EducationalContentPublisher::COMPETITOR_HOSTS as $host) {
            $this->assertStringNotContainsString($host, (string) $blog->content);
        }

        $plain = html_entity_decode(strip_tags((string) $blog->content), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $faq = $blog->seo_schema[0] ?? null;
        $this->assertSame('FAQPage', $faq['@type'] ?? null);
        $this->assertSame('https://schema.org', $faq['@context'] ?? null);
        $this->assertSame('https://peptidemap.com/blog/selank-vs-semax#faq', $faq['@id'] ?? null);
        $this->assertCount(8, $faq['mainEntity'] ?? []);
        $this->assertSame($entry['faq'], $faq);
        foreach ($faq['mainEntity'] as $entity) {
            $this->assertStringContainsString($entity['name'], $plain);
            $this->assertSame(
                $entity['acceptedAnswer']['text'],
                $this->visibleFaqAnswer($plain, $entity['name'])
            );
            $this->assertStringContainsString('### '.$entity['name'], $markdown);
            $this->assertStringContainsString($entity['acceptedAnswer']['text'], $markdown);
        }
        $this->assertSame(
            'No. Both are seven-amino-acid peptides ending in Pro-Gly-Pro, but their first four residues come from different parent molecules. Selank is Thr-Lys-Pro-Arg-Pro-Gly-Pro, built on tuftsin, an immune peptide. Semax is Met-Glu-His-Phe-Pro-Gly-Pro, built on a fragment of ACTH. They have different PubChem records (CID 11765600 and CID 9811102) and different CAS numbers.',
            $faq['mainEntity'][0]['acceptedAnswer']['text'] ?? null
        );
        $this->assertSame(
            'No. The Russian products are registered medicines made under that country\'s rules. A research-use-only vial is neither a Russian-registered medicine nor a compounded or FDA-approved drug, and FDA found that none of the websites it searched said whether their Semax was the free base or a salt. None of the studies on this page describe the identity, purity or sterility of a research-labelled product.',
            $faq['mainEntity'][7]['acceptedAnswer']['text'] ?? null
        );

        $id = $blog->id;
        $before = Blog::count();
        EducationalContentPublisher::sync();
        $this->assertSame($before, Blog::count());
        $this->assertSame(1, Blog::where('slug', $slug)->count());
        $again = Blog::where('slug', $slug)->firstOrFail();
        $this->assertSame($id, $again->id);
        $this->assertSame($cover, $again->image);
        $this->assertSame('2026-10-19', $again->published_at->toDateString());
        $this->assertFalse((bool) $again->is_featured);

        $page = $this->get('/blog/'.$slug);
        $page->assertOk();
        $page->assertSee($h1, false);
        $page->assertSee($seoTitle, false);
        $page->assertSee('https://peptidemap.com/blog/selank-vs-semax#faq', false);
        $page->assertSee('https://peptidemap.com/blog/selank-vs-semax', false);
        $page->assertSee($cover, false);
        $page->assertSee('Are Selank and Semax the same molecule?', false);
        $page->assertSee('Is a research-use-only vial the same as the Russian medicine?', false);
        $page->assertSee('20 Min Read', false);
        $page->assertDontSee('/workspace', false);
        $page->assertDontSee('CMS paste', false);
        $page->assertDontSee('CHANGES', false);
        foreach (EducationalContentPublisher::COMPETITOR_HOSTS as $host) {
            $page->assertDontSee($host, false);
        }
        $page->assertInertia(fn ($inertia) => $inertia
            ->where('blog.slug', $slug)
            ->where('blog.title', $h1)
            ->where('blog.image', $cover)
            ->where('blog.readTime', '20 Min Read')
            ->where('blog.content', function ($html) {
                return is_string($html)
                    && ! str_contains($html, '<!--')
                    && ! str_contains($html, '/workspace')
                    && ! str_contains($html, '<h1')
                    && ! str_starts_with($html, "---\n")
                    && str_contains($html, 'The two compare pages')
                    && str_contains($html, 'each by a narrow majority, according to a BMJ news report')
                    && str_contains($html, 'paper, abstract, animal-only, developer-affiliated')
                    && str_contains($html, 'urged control laboratories to be ready to identify such peptides')
                    && str_contains($html, 'FAERS reports are unverified and do not show that a product caused an event.')
                    && str_contains($html, 'Bulk drug substances nominated but withdrawn')
                    && str_contains($html, 'No published FDA evaluation (listed on FDA safety-risk page)')
                    && str_contains($html, 'An incentive for controlling agencies to prepare for future encounters of the kind.')
                    && ! str_contains($html, 'Renke')
                    && ! str_contains($html, 'with a narrow majority vote')
                    && ! str_contains($html, 'formblends.com')
                    && ! str_contains($html, 'peptides.so')
                    && ! str_contains($html, 'peptidemethods.com')
                    && ! str_contains($html, 'kinetixatx.com');
            })
        );

        $schema = json_encode($faq, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $this->assertIsString($schema);
        $page->assertSee($schema, false);

        $this->get('/sitemap.xml')->assertOk()
            ->assertSee('https://peptidemap.com/blog/selank-vs-semax', false);
    }

    public function test_eloralintide_vs_petrelintide_publishes_once_with_cover_and_matching_faq(): void
    {
        $slug = 'eloralintide-vs-petrelintide';
        $cover = '/images/educational/'.$slug.'.png';
        $h1 = 'Eloralintide vs Petrelintide: Class, Trials and Status';
        $seoTitle = 'Eloralintide vs Petrelintide: Class, Trials and Status';
        $seoDescription = 'Eloralintide (Lilly) and petrelintide (Zealand, with Roche) are investigational amylin-class peptides. Trial names, stage, and what is not known.';
        $ogTitle = 'Eloralintide vs Petrelintide: Class, Trials and Status';
        $ogDescription = 'Two investigational amylin-class peptides. Named trials, once-weekly study designs, approval status, and results this page does not compare.';

        $catalog = (new \ReflectionMethod(EducationalContentPublisher::class, 'catalog'))->invoke(null);
        $entry = collect($catalog)->firstWhere('slug', $slug);
        $this->assertIsArray($entry);
        $catalogSlugs = array_column($catalog, 'slug');
        $this->assertContains('eloralintide-vs-petrelintide', $catalogSlugs);
        $this->assertContains('orforglipron-vs-oral-semaglutide-compare', $catalogSlugs);
        $this->assertSame('eloralintide-vs-petrelintide.md', $entry['file']);
        $this->assertSame('eloralintide-vs-petrelintide.png', $entry['image_file']);
        $this->assertCount(6, $entry['faq']['mainEntity'] ?? []);
        $this->assertSame('https://peptidemap.com/blog/eloralintide-vs-petrelintide#faq', $entry['faq']['@id'] ?? null);
        $this->assertLessThanOrEqual(60, strlen($h1));
        $this->assertLessThanOrEqual(60, strlen($seoTitle));
        $this->assertLessThanOrEqual(60, strlen($ogTitle));
        $this->assertLessThanOrEqual(155, strlen($seoDescription));
        $this->assertLessThanOrEqual(155, strlen($ogDescription));

        $markdown = (string) file_get_contents(resource_path('content/educational/'.$slug.'.md'));
        $words = $this->renderedWordCount($markdown);
        $this->assertSame(1894, $words);
        $this->assertGreaterThan(1840, $words);
        $this->assertSame(((int) ceil($words / 230)).' Min Read', $entry['read_time']);
        $this->assertSame('9 Min Read', $entry['read_time']);

        $this->assertSame(1, Blog::where('slug', $slug)->count());
        $blog = Blog::where('slug', $slug)->firstOrFail();
        $this->assertSame($h1, $blog->title);
        $this->assertSame($entry['lede'], $blog->description);
        $this->assertSame($seoTitle, $blog->seo_page_title);
        $this->assertSame($seoDescription, $blog->seo_description);
        $this->assertSame($ogTitle, $blog->seo_og_title);
        $this->assertSame($ogDescription, $blog->seo_og_description);
        $this->assertSame($cover, $blog->image);
        $this->assertSame('https://peptidemap.com'.$cover, $blog->seo_og_image);
        $this->assertSame('2026-10-22', $blog->published_at->toDateString());
        $this->assertSame('Research', $blog->blog_type);
        $this->assertSame('9 Min Read', $blog->read_time);
        $this->assertSame('Peptidemap', $blog->author_name);
        $this->assertFalse((bool) $blog->is_featured);
        $this->assertSame('published', $blog->status);
        $this->assertSame($entry['faq'], $blog->seo_schema[0] ?? null);
        $this->assertFileExists(public_path('images/educational/'.$slug.'.png'));
        $this->assertFileExists(resource_path('content/educational/'.$slug.'.md'));
        $this->assertFileExists(resource_path('content/educational/images/'.$slug.'.png'));

        $this->assertStringNotContainsString('<!--', $markdown);
        $this->assertStringNotContainsString('/workspace', $markdown);
        $this->assertDoesNotMatchRegularExpression('/\A---\n/', $markdown);
        $this->assertDoesNotMatchRegularExpression('/^# [^#]/m', $markdown);
        $this->assertStringContainsString('## FAQ', $markdown);
        $this->assertStringContainsString('/compare/cagrilintide-vs-eloralintide', $markdown);
        $this->assertStringContainsString('/compare/eloralintide-vs-tirzepatide', $markdown);
        $this->assertStringContainsString('/guides/peptide-legality-fda-ruo-compounding', $markdown);
        $this->assertDoesNotMatchRegularExpression('/\d+\s*mg\b/i', $markdown);
        $pageCopy = $markdown."\n".json_encode($entry['key_points'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n".json_encode($entry['faq'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $this->assertDoesNotMatchRegularExpression('/[−-]\d+(\.\d+)?%/u', $pageCopy);
        $this->assertDoesNotMatchRegularExpression('/\d+(\.\d+)?%/u', $pageCopy);
        foreach (EducationalContentPublisher::COMPETITOR_HOSTS as $host) {
            $this->assertStringNotContainsString($host, $markdown);
        }

        $this->assertStringNotContainsString('<!--', (string) $blog->content);
        $this->assertStringNotContainsString('/workspace', (string) $blog->content);
        $this->assertStringNotContainsString('<h1', (string) $blog->content);
        foreach (EducationalContentPublisher::COMPETITOR_HOSTS as $host) {
            $this->assertStringNotContainsString($host, (string) $blog->content);
        }

        $plain = html_entity_decode(strip_tags((string) $blog->content), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $faq = $blog->seo_schema[0] ?? null;
        $this->assertSame('FAQPage', $faq['@type'] ?? null);
        $this->assertSame('https://schema.org', $faq['@context'] ?? null);
        $this->assertSame('https://peptidemap.com/blog/eloralintide-vs-petrelintide#faq', $faq['@id'] ?? null);
        $this->assertCount(6, $faq['mainEntity'] ?? []);
        $this->assertSame($entry['faq'], $faq);
        foreach ($faq['mainEntity'] as $entity) {
            $this->assertStringContainsString($entity['name'], $plain);
            $this->assertSame(
                $entity['acceptedAnswer']['text'],
                $this->visibleFaqAnswer($plain, $entity['name'])
            );
        }

        $id = $blog->id;
        $before = Blog::count();
        EducationalContentPublisher::sync();
        $this->assertSame($before, Blog::count());
        $this->assertSame(1, Blog::where('slug', $slug)->count());
        $again = Blog::where('slug', $slug)->firstOrFail();
        $this->assertSame($id, $again->id);
        $this->assertSame($cover, $again->image);

        $page = $this->get('/blog/'.$slug);
        $page->assertOk();
        $page->assertSee($h1, false);
        $page->assertSee('Are eloralintide and petrelintide the same molecule?', false);
        $page->assertSee('Is a research-use vial the same as the trial drug?', false);
        $page->assertDontSee('/workspace', false);
        foreach (EducationalContentPublisher::COMPETITOR_HOSTS as $host) {
            $page->assertDontSee($host, false);
        }
        $page->assertInertia(fn ($inertia) => $inertia
            ->where('blog.slug', $slug)
            ->where('blog.title', $h1)
            ->where('blog.content', function ($html) {
                return is_string($html)
                    && ! str_contains($html, '<!--')
                    && ! str_contains($html, '/workspace')
                    && ! str_contains($html, '<h1')
                    && str_contains($html, 'NCT06662539')
                    && str_contains($html, '/guides/peptide-legality-fda-ruo-compounding');
            })
        );

        $schema = json_encode($faq, JSON_UNESCAPED_SLASHES);
        $this->assertIsString($schema);
        $page->assertSee($schema, false);
    }

    public function test_dose_arm_blogs_omit_milligram_labels_outside_sources_and_match_faq(): void
    {
        $pattern = '/\b\d+(\.\d+)?\s?mg\b(?!\/dL)/i';
        $expected = [
            'orforglipron-vs-tirzepatide' => [1496, '7 Min Read'],
            'cagrilintide-vs-eloralintide' => [1486, '7 Min Read'],
            'eloralintide-tirzepatide-vs-retatrutide' => [1765, '8 Min Read'],
        ];

        foreach ($expected as $slug => [$words, $readTime]) {
            $this->assertContains($slug, EducationalContentPublisher::blogSlugs());
            $this->assertContains($slug, config('peptidemap.faq_render_allowlist.blog'));

            $markdown = (string) file_get_contents(resource_path('content/educational/'.$slug.'.md'));
            $this->assertSame($words, $this->renderedWordCount($markdown), $slug);
            $this->assertSame(((int) ceil($words / 230)).' Min Read', $readTime);

            $blog = Blog::where('slug', $slug)->firstOrFail();
            $this->assertSame($readTime, $blog->read_time, $slug);
            foreach ([
                (string) $blog->description,
                (string) $blog->seo_description,
                (string) $blog->seo_og_description,
                implode("\n", $blog->key_points ?? []),
            ] as $prose) {
                $this->assertDoesNotMatchRegularExpression($pattern, $prose, $slug);
            }

            $plain = html_entity_decode(strip_tags((string) $blog->content), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $stored = collect($blog->seo_schema)->first(
                fn ($block) => is_array($block) && ($block['@type'] ?? null) === 'FAQPage'
            );
            $this->assertIsArray($stored, $slug);
            foreach ($stored['mainEntity'] as $entity) {
                $this->assertSame(
                    $entity['acceptedAnswer']['text'],
                    $this->visibleFaqAnswer($plain, $entity['name']),
                    $slug.' '.$entity['name']
                );
            }

            $response = $this->get('/blog/'.$slug)->assertOk();
            $faqPage = null;
            preg_match_all('/<script type="application\/ld\+json">\s*(.*?)\s*<\/script>/s', $response->getContent(), $matches);
            foreach ($matches[1] as $json) {
                $data = json_decode($json, true);
                if (is_array($data) && ($data['@type'] ?? null) === 'FAQPage') {
                    $faqPage = $data;
                    break;
                }
            }
            $this->assertIsArray($faqPage, $slug);
            $this->assertSame($stored['mainEntity'], $faqPage['mainEntity'], $slug);

            $pairs = [];
            foreach ($faqPage['mainEntity'] as $entity) {
                $answer = $entity['acceptedAnswer']['text'];
                $this->assertDoesNotMatchRegularExpression($pattern, $entity['name']."\n".$answer, $slug);
                $pairs[] = [
                    'question' => $entity['name'],
                    'answer' => $answer,
                ];
            }
            $encoded = json_encode($faqPage, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $this->assertIsString($encoded);
            $this->assertDoesNotMatchRegularExpression($pattern, $encoded, $slug);

            $response->assertInertia(fn ($page) => $page
                ->where('faqs', $pairs)
                ->where('blog.content', function ($content) use ($pattern, $slug) {
                    $this->assertIsString($content);
                    $parts = preg_split('/<h2>\s*Sources\s*<\/h2>/i', $content, 2);
                    $this->assertCount(2, $parts, $slug);
                    $this->assertDoesNotMatchRegularExpression($pattern, $parts[0], $slug);
                    if ($slug === 'cagrilintide-vs-eloralintide') {
                        $this->assertStringContainsString('tirzepatide 15 mg', $parts[1]);
                    }

                    return true;
                })
            );
        }
    }

    public function test_orforglipron_vs_oral_semaglutide_compare_page_publishes_once_with_matching_faq(): void
    {
        $slug = 'orforglipron-vs-oral-semaglutide-compare';
        $public = 'https://peptidemap.com/compare/orforglipron-vs-oral-semaglutide';
        $cover = '/images/educational/'.$slug.'.png';
        $h1 = 'Orforglipron vs Oral Semaglutide Tablets: Labels, US/EU/UK';
        $seoTitle = $h1;
        $seoDescription = 'Orforglipron vs oral semaglutide: molecule type, US and EU status on 22 October 2026, label food and water conditions, and trial design. Educational only.';
        $ogDescription = 'Small-molecule orforglipron versus Novo\'s peptide tablet: US and EU status on 22 October 2026, label food and water conditions, and trial designs.';

        $catalog = (new \ReflectionMethod(EducationalContentPublisher::class, 'catalog'))->invoke(null);
        $entry = collect($catalog)->firstWhere('slug', $slug);
        $this->assertIsArray($entry);
        $this->assertContains($slug, array_column($catalog, 'slug'));
        $this->assertSame('orforglipron-vs-oral-semaglutide-compare.md', $entry['file']);
        $this->assertSame('orforglipron-vs-oral-semaglutide-compare.png', $entry['image_file']);
        $this->assertSame('14 Min Read', $entry['read_time']);
        $this->assertCount(6, $entry['faq']['mainEntity'] ?? []);
        $this->assertSame($public.'#faq', $entry['faq']['@id'] ?? null);
        $this->assertSame(58, strlen($h1));
        $this->assertSame(58, strlen($seoTitle));
        $this->assertSame(154, strlen($seoDescription));
        $this->assertSame(146, strlen($ogDescription));
        $this->assertLessThanOrEqual(60, strlen($seoTitle));
        $this->assertLessThanOrEqual(155, strlen($seoDescription));
        $this->assertLessThanOrEqual(155, strlen($ogDescription));

        $markdown = (string) file_get_contents(resource_path('content/educational/'.$slug.'.md'));
        $words = $this->renderedWordCount($markdown);
        $this->assertSame(3017, $words);
        $this->assertSame((int) ceil($words / 230).' Min Read', $entry['read_time']);
        $this->assertStringNotContainsString('<!--', $markdown);
        $this->assertStringNotContainsString('/workspace', $markdown);
        $this->assertDoesNotMatchRegularExpression('/\A---\n/', $markdown);
        $this->assertDoesNotMatchRegularExpression('/^# [^#]/m', $markdown);
        $this->assertDoesNotMatchRegularExpression('/\d+\s*mg\b/i', $markdown);
        $this->assertDoesNotMatchRegularExpression('/\bwinner\b/i', $markdown);
        $this->assertStringNotContainsString('%', $markdown);
        $this->assertStringContainsString('## FAQ', $markdown);
        $this->assertStringContainsString('/blog/orforglipron-vs-oral-semaglutide', $markdown);
        $this->assertStringContainsString('/guides/peptide-legality-fda-ruo-compounding', $markdown);
        $this->assertStringContainsString('As of 22 October 2026', $markdown);
        $this->assertStringContainsString('pending a European Commission decision', $markdown);
        $this->assertStringContainsString('company-reported press release', $markdown);
        $this->assertStringNotContainsString('company announcement', $markdown);
        $this->assertSame(5, substr_count($markdown, 'developer-affiliated. https://'));
        $this->assertStringContainsString('which is developer-affiliated', $markdown);
        $this->assertStringContainsString('not substitutable strength-for-strength', $markdown);
        $this->assertStringContainsString('non-peptide chemical name and formula', $markdown);
        $this->assertStringContainsString('### United Kingdom', $markdown);
        $this->assertStringContainsString('https://www.gov.uk/government/news/uk-first-in-europe-to-authorise-orforglipron-for-weight-management-and-type-2-diabetes', $markdown);
        $this->assertStringContainsString('https://www.ema.europa.eu/en/documents/smop/chmp-post-authorisation-summary-positive-opinion-wegovy-x-0000296344_en.pdf', $markdown);
        $this->assertStringNotContainsString('https://www.ema.europa.eu/en/medicines/human/variation/wegovy', $markdown);
        $this->assertDoesNotMatchRegularExpression('/\d+(?:\.\d+)?\s*(?:%|percent)/i', $markdown);
        foreach (EducationalContentPublisher::COMPETITOR_HOSTS as $host) {
            $this->assertStringNotContainsString($host, $markdown);
        }

        $this->assertSame(1, Blog::where('slug', $slug)->count());
        $blog = Blog::where('slug', $slug)->firstOrFail();
        $existing = Blog::where('slug', 'orforglipron-vs-oral-semaglutide')->firstOrFail();
        $this->assertSame('Orforglipron vs Oral Semaglutide: What the ACHIEVE-3 Head-to-Head Trial Reported', $existing->title);
        $this->assertSame($h1, $blog->title);
        $this->assertSame($entry['lede'], $blog->description);
        $this->assertSame(278, strlen($blog->description));
        $this->assertSame($seoTitle, $blog->seo_page_title);
        $this->assertSame($seoDescription, $blog->seo_description);
        $this->assertSame($seoTitle, $blog->seo_og_title);
        $this->assertSame($ogDescription, $blog->seo_og_description);
        $this->assertSame($cover, $blog->image);
        $this->assertSame('https://peptidemap.com'.$cover, $blog->seo_og_image);
        $this->assertSame('2026-10-22', $blog->published_at->toDateString());
        $this->assertSame('Research', $blog->blog_type);
        $this->assertSame('14 Min Read', $blog->read_time);
        $this->assertSame('Peptidemap', $blog->author_name);
        $this->assertFalse((bool) $blog->is_featured);
        $this->assertSame('published', $blog->status);
        $this->assertSame($entry['faq'], $blog->seo_schema[0] ?? null);
        $this->assertFileExists(public_path('images/educational/'.$slug.'.png'));
        $this->assertFileExists(resource_path('content/educational/images/'.$slug.'.png'));

        $plain = html_entity_decode(strip_tags((string) $blog->content), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $faq = $blog->seo_schema[0] ?? null;
        $this->assertSame('FAQPage', $faq['@type'] ?? null);
        $this->assertSame($public.'#faq', $faq['@id'] ?? null);
        $this->assertCount(6, $faq['mainEntity'] ?? []);
        foreach ($faq['mainEntity'] as $entity) {
            $this->assertStringContainsString($entity['name'], $plain);
            $this->assertSame(
                $entity['acceptedAnswer']['text'],
                $this->visibleFaqAnswer($plain, $entity['name'])
            );
        }
        $this->assertStringNotContainsString('<h1', (string) $blog->content);
        $this->assertStringNotContainsString('/workspace', (string) $blog->content);

        $id = $blog->id;
        $before = Blog::count();
        EducationalContentPublisher::sync();
        $this->assertSame($before, Blog::count());
        $this->assertSame($id, Blog::where('slug', $slug)->firstOrFail()->id);

        $page = $this->get('/compare/orforglipron-vs-oral-semaglutide');
        $page->assertOk();
        $page->assertSee($h1, false);
        $page->assertSee($seoTitle, false);
        $page->assertSee($public.'#faq', false);
        $page->assertSee($public, false);
        $page->assertSee('Is orforglipron a peptide?', false);
        $page->assertSee('Is a research-use listing the same as the approved tablet?', false);
        $page->assertSee('14 Min Read', false);
        $page->assertDontSee('/workspace', false);
        foreach (EducationalContentPublisher::COMPETITOR_HOSTS as $host) {
            $page->assertDontSee($host, false);
        }
        $pairs = array_map(
            fn (array $entity) => [
                'question' => $entity['name'],
                'answer' => $entity['acceptedAnswer']['text'],
            ],
            $faq['mainEntity']
        );
        $page->assertInertia(fn ($inertia) => $inertia
            ->component('Frontend/BlogDetail')
            ->where('blog.slug', $slug)
            ->where('blog.title', $h1)
            ->where('blog.readTime', '14 Min Read')
            ->where('seo.canonical', $public)
            ->where('faqs', $pairs)
            ->where('blog.content', function ($content) use ($pairs) {
                $this->assertIsString($content);
                $this->assertDoesNotMatchRegularExpression(
                    '/<h2>\s*(?:FAQs?|Frequently Asked Questions)\s*<\/h2>/i',
                    $content
                );
                foreach ($pairs as $pair) {
                    $this->assertStringNotContainsString($pair['question'], $content);
                }

                return true;
            })
        );

        $schema = json_encode($faq, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $this->assertIsString($schema);
        $page->assertSee($schema, false);

        $this->get('/compare/oral-semaglutide-vs-orforglipron')
            ->assertRedirect('/compare/orforglipron-vs-oral-semaglutide');
        $this->get('/blog/'.$slug)
            ->assertRedirect('/compare/orforglipron-vs-oral-semaglutide');

        $sitemap = $this->get('/sitemap.xml');
        $sitemap->assertOk();
        $sitemap->assertSee($public, false);
        $sitemap->assertSee('https://peptidemap.com/blog/orforglipron-vs-oral-semaglutide', false);
        $sitemap->assertDontSee('https://peptidemap.com/blog/'.$slug, false);
    }

    public function test_503a_peptide_policy_pages_publish_with_matching_faq(): void
    {
        $catalog = (new \ReflectionMethod(EducationalContentPublisher::class, 'catalog'))->invoke(null);

        $guideSlug = 'compounded-vs-ruo-peptides';
        $guideH1 = 'Compounded vs RUO Peptides: What the Draft HHS 503A Policy Covers';
        $guideSeo = 'Compounded vs RUO Peptides: The Draft HHS 503A Policy';
        $guideDescription = 'How the draft HHS 503A peptide enforcement-discretion policy works, what it does not do, and how compounded drugs differ from RUO-labelled peptides.';
        $guideEntry = collect($catalog)->firstWhere('slug', $guideSlug);
        $this->assertIsArray($guideEntry);
        $this->assertSame('guide', $guideEntry['kind']);
        $this->assertLessThanOrEqual(60, strlen($guideSeo));
        $this->assertLessThanOrEqual(60, strlen($guideEntry['og_title']));
        $this->assertLessThanOrEqual(155, strlen($guideDescription));
        $this->assertLessThanOrEqual(155, strlen($guideEntry['og_description']));
        $this->assertSame($guideSeo, $guideEntry['seo_title']);
        $this->assertSame($guideDescription, $guideEntry['seo_description']);

        $guideMarkdown = (string) file_get_contents(resource_path('content/educational/'.$guideSlug.'.md'));
        $guideWords = $this->renderedWordCount($guideMarkdown);
        $this->assertSame(4349, $guideWords);
        $this->assertSame('19 Min Read', ((int) ceil($guideWords / 230)).' Min Read');
        $this->assertSame('19 Min Read', $guideEntry['read_time']);
        $this->assertStringContainsString('## FAQ', $guideMarkdown);
        $this->assertDoesNotMatchRegularExpression('/^# [^#]/m', $guideMarkdown);
        $this->assertDoesNotMatchRegularExpression('/\A---\n/', $guideMarkdown);

        $this->assertSame(1, EducationalGuide::where('slug', $guideSlug)->count());
        $guide = EducationalGuide::where('slug', $guideSlug)->firstOrFail();
        $this->assertSame($guideH1, $guide->title);
        $this->assertSame($guideEntry['lede'], $guide->description);
        $this->assertSame($guideSeo, $guide->seo_page_title);
        $this->assertSame($guideDescription, $guide->seo_description);
        $this->assertSame('19 Min Read', $guide->reading_time);
        $this->assertSame('2026-10-29', $guide->published_at->toDateString());
        $this->assertSame($guideEntry['faq'], $guide->seo_schema[0] ?? null);
        $this->assertFileExists(public_path('images/educational/'.$guideSlug.'.png'));

        $guidePlain = html_entity_decode(strip_tags((string) $guide->content), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $this->assertCount(6, $guide->seo_schema[0]['mainEntity'] ?? []);
        foreach ($guide->seo_schema[0]['mainEntity'] as $entity) {
            $this->assertStringContainsString('### '.$entity['name'], $guideMarkdown);
            $this->assertStringContainsString($entity['acceptedAnswer']['text'], $guideMarkdown);
            $this->assertSame(
                $entity['acceptedAnswer']['text'],
                $this->visibleFaqAnswer($guidePlain, $entity['name'])
            );
        }

        $guidePage = $this->get('/guides/'.$guideSlug);
        $guidePage->assertOk();
        $guidePage->assertSee($guideH1, false);
        $guidePage->assertSee($guideSeo, false);
        $guidePage->assertSee('19 Min Read', false);
        $guidePage->assertSee('https://peptidemap.com/guides/'.$guideSlug.'#faq', false);
        $guidePage->assertSee('https://peptidemap.com/guides/'.$guideSlug, false);
        $guidePage->assertSee('Did FDA approve these six peptides?', false);
        $guidePage->assertSee('Did FDA scientists support it?', false);
        $guideSchema = json_encode($guide->seo_schema[0], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $this->assertIsString($guideSchema);
        $guidePage->assertSee($guideSchema, false);
        $guidePage->assertInertia(fn ($inertia) => $inertia
            ->component('Frontend/GuideArticle')
            ->where('guide.slug', $guideSlug)
            ->where('guide.title', $guideH1)
            ->where('guide.readingTime', '19 Min Read')
        );

        $blogSlug = 'hhs-503a-peptide-enforcement-discretion-2026';
        $blogH1 = 'Six Peptides Named in the Draft HHS 503A Enforcement-Discretion Policy';
        $blogSeo = 'Six Peptides in the Draft HHS 503A Policy: What It Means';
        $blogDescription = 'HHS named six peptides in a draft, non-binding 503A enforcement-discretion policy. See the timeline, the scope, and what is still pending in 2026.';
        $blogEntry = collect($catalog)->firstWhere('slug', $blogSlug);
        $this->assertIsArray($blogEntry);
        $this->assertSame('blog', $blogEntry['kind']);
        $this->assertContains($blogSlug, EducationalContentPublisher::blogSlugs());
        $this->assertContains($blogSlug, config('peptidemap.faq_render_allowlist.blog'));
        $this->assertLessThanOrEqual(60, strlen($blogSeo));
        $this->assertLessThanOrEqual(60, strlen($blogEntry['og_title']));
        $this->assertLessThanOrEqual(155, strlen($blogDescription));
        $this->assertLessThanOrEqual(155, strlen($blogEntry['og_description']));
        $this->assertSame($blogSeo, $blogEntry['seo_title']);
        $this->assertSame($blogDescription, $blogEntry['seo_description']);

        $blogMarkdown = (string) file_get_contents(resource_path('content/educational/'.$blogSlug.'.md'));
        $blogWords = $this->renderedWordCount($blogMarkdown);
        $this->assertSame(910, $blogWords);
        $this->assertSame('4 Min Read', ((int) ceil($blogWords / 230)).' Min Read');
        $this->assertSame('4 Min Read', $blogEntry['read_time']);
        $this->assertStringContainsString('## FAQ', $blogMarkdown);
        $this->assertStringContainsString('/guides/compounded-vs-ruo-peptides', $blogMarkdown);
        $this->assertDoesNotMatchRegularExpression('/^# [^#]/m', $blogMarkdown);
        $this->assertDoesNotMatchRegularExpression('/\A---\n/', $blogMarkdown);
        foreach (EducationalContentPublisher::COMPETITOR_HOSTS as $host) {
            $this->assertStringNotContainsString($host, $blogMarkdown);
            $this->assertStringNotContainsString($host, $guideMarkdown);
        }

        $this->assertSame(1, Blog::where('slug', $blogSlug)->count());
        $blog = Blog::where('slug', $blogSlug)->firstOrFail();
        $this->assertSame($blogH1, $blog->title);
        $this->assertSame($blogEntry['lede'], $blog->description);
        $this->assertSame($blogSeo, $blog->seo_page_title);
        $this->assertSame($blogDescription, $blog->seo_description);
        $this->assertSame('4 Min Read', $blog->read_time);
        $this->assertSame('2026-10-29', $blog->published_at->toDateString());
        $this->assertSame('Regulation', $blog->blog_type);
        $this->assertSame($blogEntry['key_points'], $blog->key_points);
        $this->assertSame($blogEntry['faq'], $blog->seo_schema[0] ?? null);
        $this->assertFileExists(public_path('images/educational/'.$blogSlug.'.png'));

        $blogPlain = html_entity_decode(strip_tags((string) $blog->content), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $this->assertCount(4, $blog->seo_schema[0]['mainEntity'] ?? []);
        foreach ($blog->seo_schema[0]['mainEntity'] as $entity) {
            $this->assertStringContainsString('### '.$entity['name'], $blogMarkdown);
            $this->assertStringContainsString($entity['acceptedAnswer']['text'], $blogMarkdown);
            $this->assertSame(
                $entity['acceptedAnswer']['text'],
                $this->visibleFaqAnswer($blogPlain, $entity['name'])
            );
        }

        $blogId = $blog->id;
        $before = Blog::count();
        EducationalContentPublisher::sync();
        $this->assertSame($before, Blog::count());
        $this->assertSame($blogId, Blog::where('slug', $blogSlug)->firstOrFail()->id);

        $blogPage = $this->get('/blog/'.$blogSlug);
        $blogPage->assertOk();
        $blogPage->assertSee($blogH1, false);
        $blogPage->assertSee($blogSeo, false);
        $blogPage->assertSee('4 Min Read', false);
        $blogPage->assertSee('https://peptidemap.com/blog/'.$blogSlug.'#faq', false);
        $blogPage->assertSee('https://peptidemap.com/blog/'.$blogSlug, false);
        $blogPage->assertSee('Is this an FDA approval?', false);
        $blogPage->assertSee('Does it cover RUO-labelled products?', false);
        $blogSchema = json_encode($blog->seo_schema[0], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $this->assertIsString($blogSchema);
        $blogPage->assertSee($blogSchema, false);
        $pairs = array_map(
            fn (array $entity) => [
                'question' => $entity['name'],
                'answer' => $entity['acceptedAnswer']['text'],
            ],
            $blog->seo_schema[0]['mainEntity']
        );
        $blogPage->assertInertia(fn ($inertia) => $inertia
            ->component('Frontend/BlogDetail')
            ->where('blog.slug', $blogSlug)
            ->where('blog.title', $blogH1)
            ->where('blog.readTime', '4 Min Read')
            ->where('faqs', $pairs)
            ->where('blog.content', function ($content) use ($pairs) {
                $this->assertIsString($content);
                $this->assertDoesNotMatchRegularExpression(
                    '/<h2>\s*(?:FAQs?|Frequently Asked Questions)\s*<\/h2>/i',
                    $content
                );
                foreach ($pairs as $pair) {
                    $this->assertStringNotContainsString($pair['question'], $content);
                }

                return true;
            })
        );

        $this->get('/sitemap.xml')->assertOk()
            ->assertSee('https://peptidemap.com/guides/'.$guideSlug, false)
            ->assertSee('https://peptidemap.com/blog/'.$blogSlug, false);
    }

    public function test_503a_peptide_policy_pages_omit_hhs_fda_doses_and_percentages(): void
    {
        $dose = '/\d+(?:\.\d+)?\s*mg\b/i';
        $percentage = '/%|percent/i';

        $guide = EducationalGuide::where('slug', 'compounded-vs-ruo-peptides')->firstOrFail();
        $guideFaq = json_encode($guide->seo_schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $guideCopy = implode("\n", [
            (string) file_get_contents(resource_path('content/educational/compounded-vs-ruo-peptides.md')),
            (string) $guide->title,
            (string) $guide->description,
            (string) $guide->seo_page_title,
            (string) $guide->seo_description,
            (string) $guide->content,
            (string) $guideFaq,
        ]);

        $blog = Blog::where('slug', 'hhs-503a-peptide-enforcement-discretion-2026')->firstOrFail();
        $blogFaq = json_encode($blog->seo_schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $blogCopy = implode("\n", [
            (string) file_get_contents(resource_path('content/educational/hhs-503a-peptide-enforcement-discretion-2026.md')),
            (string) $blog->title,
            (string) $blog->description,
            (string) $blog->seo_page_title,
            (string) $blog->seo_description,
            implode("\n", $blog->key_points ?? []),
            (string) $blog->content,
            (string) $blogFaq,
        ]);

        foreach (['guide' => $guideCopy, 'blog' => $blogCopy] as $label => $text) {
            $this->assertStringNotContainsString('HHS/FDA', $text, $label);
            $this->assertDoesNotMatchRegularExpression($dose, $text, $label);
            // Percent-encoded bytes inside a source URL (e.g. the Kentucky
            // alert PDF, added 23 Nov 2026) are not figures.
            $this->assertDoesNotMatchRegularExpression($percentage, preg_replace('~https?://\S+~', '', $text) ?? $text, $label);
        }

        $this->get('/guides/compounded-vs-ruo-peptides')->assertOk();
        $this->get('/blog/hhs-503a-peptide-enforcement-discretion-2026')->assertOk();
    }

    public function test_sync_only_updates_listed_slugs_and_rejects_unknown_ones(): void
    {
        $guideSentinel = 'SENTINEL legality body that syncOnly must not replace.';
        $blogSentinel = 'SENTINEL evidence blog body that syncOnly must not replace.';

        $legality = EducationalGuide::where('slug', 'peptide-legality-fda-ruo-compounding')->firstOrFail();
        $legality->content = $guideSentinel;
        $legality->reading_time = '99 Min Read';
        $legality->save();

        $evidence = Blog::where('slug', 'bpc-157-vs-tb-500-evidence')->firstOrFail();
        $evidence->content = $blogSentinel;
        $evidence->read_time = '99 Min Read';
        $evidence->save();

        $policyGuide = EducationalGuide::where('slug', 'compounded-vs-ruo-peptides')->firstOrFail();
        $policyGuideId = $policyGuide->id;
        $policyGuide->content = 'STALE GUIDE';
        $policyGuide->save();

        Blog::where('slug', 'hhs-503a-peptide-enforcement-discretion-2026')->delete();
        $blogCount = Blog::count();

        try {
            EducationalContentPublisher::syncOnly([
                'compounded-vs-ruo-peptides',
                'not-in-the-catalog',
            ]);
            $this->fail('An unknown slug should throw before any row is written.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('not-in-the-catalog', $e->getMessage());
        }

        $this->assertSame('STALE GUIDE', EducationalGuide::where('slug', 'compounded-vs-ruo-peptides')->firstOrFail()->content);
        $this->assertSame($guideSentinel, EducationalGuide::where('slug', 'peptide-legality-fda-ruo-compounding')->firstOrFail()->content);
        $this->assertSame($blogSentinel, Blog::where('slug', 'bpc-157-vs-tb-500-evidence')->firstOrFail()->content);
        $this->assertNull(Blog::where('slug', 'hhs-503a-peptide-enforcement-discretion-2026')->first());

        EducationalContentPublisher::syncOnly([
            'compounded-vs-ruo-peptides',
            'hhs-503a-peptide-enforcement-discretion-2026',
        ]);

        $this->assertSame($guideSentinel, EducationalGuide::where('slug', 'peptide-legality-fda-ruo-compounding')->firstOrFail()->content);
        $this->assertSame('99 Min Read', EducationalGuide::where('slug', 'peptide-legality-fda-ruo-compounding')->firstOrFail()->reading_time);
        $this->assertSame($blogSentinel, Blog::where('slug', 'bpc-157-vs-tb-500-evidence')->firstOrFail()->content);
        $this->assertSame('99 Min Read', Blog::where('slug', 'bpc-157-vs-tb-500-evidence')->firstOrFail()->read_time);

        $updatedGuide = EducationalGuide::where('slug', 'compounded-vs-ruo-peptides')->firstOrFail();
        $this->assertSame($policyGuideId, $updatedGuide->id);
        $this->assertStringNotContainsString('STALE GUIDE', (string) $updatedGuide->content);
        $this->assertStringContainsString('federal district courts in California and Texas', (string) $updatedGuide->content);
        $this->assertSame('19 Min Read', $updatedGuide->reading_time);

        $this->assertSame($blogCount + 1, Blog::count());
        $createdBlog = Blog::where('slug', 'hhs-503a-peptide-enforcement-discretion-2026')->firstOrFail();
        $this->assertSame('4 Min Read', $createdBlog->read_time);
        $this->assertStringContainsString('HHS Office of the Secretary', (string) $createdBlog->content);
    }

    /**
     * Words in the body as rendered to text, including sources.
     * Table pipes, heading and list markers, and link URLs are not words.
     */
    private function renderedWordCount(string $markdown): int
    {
        $html = \App\Support\SimpleMarkdown::toHtml($markdown);
        $text = html_entity_decode(preg_replace('/<[^>]+>/', ' ', $html) ?? $html, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return preg_match_all('/\S+/', $text);
    }

    private function visibleFaqAnswer(string $plain, string $question): string
    {
        $start = strpos($plain, $question);
        $this->assertNotFalse($start, $question);
        $after = trim(substr($plain, $start + strlen($question)));
        $next = strpos($after, "\n");
        if ($next === false) {
            return trim($after);
        }

        $answer = trim(substr($after, 0, $next));
        if ($answer === '') {
            $rest = trim(substr($after, $next));
            $end = strpos($rest, "\n");

            return trim($end === false ? $rest : substr($rest, 0, $end));
        }

        return $answer;
    }
}
