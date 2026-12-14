import { BlogListPage } from '@/components/landing/blog-list-page';

export default function BlogIndex({
    posts,
}: {
    posts: App.Data.Platform.BlogPostCardData[];
}) {
    return <BlogListPage posts={posts} />;
}
