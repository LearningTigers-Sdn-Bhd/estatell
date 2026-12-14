import { BlogListPage } from '@/components/landing/blog-list-page';

export default function BlogCategory({
    category,
    posts,
    categories,
}: {
    category: App.Data.Platform.BlogCategoryPageData;
    posts: App.Data.Platform.BlogPostCardData[];
    categories: App.Data.Platform.BlogCategoryLinkData[];
}) {
    return (
        <BlogListPage
            posts={posts}
            categories={categories}
            category={category}
        />
    );
}
