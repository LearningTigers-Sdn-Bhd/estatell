import { Newspaper, Tags } from 'lucide-react';
import type { TabLink } from '@/components/pms/tab-links';
import { index } from '@/routes/admin/blog';
import { index as categoriesIndex } from '@/routes/admin/blog/categories';

/** The Posts and Categories tabs of Admin › Blog, for the tab bar and the breadcrumbs. */
export function blogTabs(): TabLink[] {
    return [
        { value: 'posts', label: 'Posts', icon: Newspaper, href: index() },
        {
            value: 'categories',
            label: 'Categories',
            icon: Tags,
            href: categoriesIndex(),
        },
    ];
}
