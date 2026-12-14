import { BlogListPage } from '@/components/landing/blog-list-page';

export default function BlogIndex({
    posts,
    categories,
}: {
    posts: App.Data.Platform.BlogPostCardData[];
    categories: App.Data.Platform.BlogCategoryLinkData[];
}) {
    return <BlogListPage posts={posts} categories={categories} />;
}
