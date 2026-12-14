import { BlogPostPage } from '@/components/landing/blog-post-page';

export default function BlogShow({
    post,
}: {
    post: App.Data.Platform.BlogPostPageData;
}) {
    return <BlogPostPage post={post} />;
}
