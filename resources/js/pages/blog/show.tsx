import { BlogPostPage } from '@/components/landing/blog-post-page';

export default function BlogShow({
    post,
    related,
}: {
    post: App.Data.Platform.BlogPostPageData;
    related: App.Data.Platform.BlogPostCardData[];
}) {
    return <BlogPostPage post={post} related={related} />;
}
