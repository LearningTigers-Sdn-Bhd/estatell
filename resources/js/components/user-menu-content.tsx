import { Link, router, usePage } from '@inertiajs/react';
import { BookOpen, LayoutDashboard, LogOut, UserCog } from 'lucide-react';
import {
    DropdownMenuGroup,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
} from '@/components/ui/dropdown-menu';
import { UserInfo } from '@/components/user-info';
import { useMobileNavigation } from '@/hooks/use-mobile-navigation';
import { logout } from '@/routes';
import { edit } from '@/routes/account/profile';
import { redirect as homeRedirect } from '@/routes/home';
import type { User } from '@/types';

type Props = {
    user: User;
    showWorkspace?: boolean;
};

export function UserMenuContent({ user, showWorkspace = false }: Props) {
    const cleanup = useMobileNavigation();
    // The docs are written for hotel staff, so portal, partner and admin users do not see the link.
    const { docsUrl, property } = usePage().props;

    const handleLogout = () => {
        cleanup();
        router.flushAll();
    };

    return (
        <>
            <DropdownMenuGroup>
                <DropdownMenuLabel className="p-0 font-normal">
                    <div className="flex items-center gap-2 px-1 py-1.5 text-left text-sm">
                        <UserInfo user={user} showEmail={true} />
                    </div>
                </DropdownMenuLabel>
            </DropdownMenuGroup>
            <DropdownMenuSeparator />
            <DropdownMenuGroup>
                {showWorkspace && (
                    <DropdownMenuItem
                        render={
                            <Link href={homeRedirect()} onClick={cleanup} />
                        }
                    >
                        <LayoutDashboard aria-hidden className="mr-2" />
                        Open workspace
                    </DropdownMenuItem>
                )}
                <DropdownMenuItem
                    render={
                        <Link
                            className="block w-full cursor-pointer"
                            href={edit()}
                            prefetch
                            onClick={cleanup}
                        />
                    }
                >
                    <UserCog className="mr-2" />
                    Account
                </DropdownMenuItem>
                {property !== null && (
                    <DropdownMenuItem
                        render={
                            <a
                                className="block w-full cursor-pointer"
                                href={docsUrl}
                                target="_blank"
                                rel="noopener noreferrer"
                            />
                        }
                    >
                        <BookOpen className="mr-2" />
                        Help & docs
                    </DropdownMenuItem>
                )}
            </DropdownMenuGroup>
            <DropdownMenuSeparator />
            <DropdownMenuItem
                nativeButton
                render={
                    <Link
                        className="block w-full cursor-pointer"
                        href={logout()}
                        as="button"
                        onClick={handleLogout}
                        data-test="logout-button"
                    />
                }
            >
                <LogOut className="mr-2" />
                Log out
            </DropdownMenuItem>
        </>
    );
}
