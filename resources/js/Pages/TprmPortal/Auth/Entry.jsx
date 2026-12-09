import PortalGuestLayout from '@/Layouts/PortalGuestLayout';

/**
 * The bare /vendor-portal page — a bookmark without the client's path, a
 * signed-out vendor, or a session that lapsed (the flash says which).
 *
 * IT DOES NOT LIST THE CLIENTS, and must not: a page enumerating every bank
 * on the platform is a customer list readable by anybody. Sign-in needs the
 * client in the path, so all this page can do is say where that link is.
 */
export default function Entry({ signedOutClient = null }) {
    return (
        <PortalGuestLayout title="Sign in">
            <h1 className="text-lg font-semibold text-gray-900">Sign in to the vendor portal</h1>

            {signedOutClient?.login_url && (
                <div className="mt-4 rounded-lg border border-blue-200 bg-blue-50 p-4">
                    <p className="text-sm text-blue-900">
                        Need to pick up where you left off{signedOutClient.name ? ` with ${signedOutClient.name}` : ''}?
                        Your saved assessment answers remain intact.
                    </p>
                    <a
                        href={signedOutClient.login_url}
                        className="mt-3 inline-flex items-center justify-center rounded-md bg-blue-700 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-800"
                    >
                        Sign back in{signedOutClient.name ? ` to ${signedOutClient.name}` : ''}
                    </a>
                </div>
            )}

            <p className="mt-3 text-sm text-gray-700">
                Each organisation you work with has its own sign-in link. Use the link from the invitation email
                that organisation sent you — it takes you straight to their sign-in page.
            </p>

            <p className="mt-3 text-sm text-gray-700">
                Bookmark that sign-in page once you reach it, so you can come back to it directly.
            </p>

            <div className="mt-5 rounded border border-gray-200 bg-gray-50 px-4 py-3 text-sm text-gray-700">
                <p className="font-medium text-gray-900">Can't find your link?</p>
                <p className="mt-1">
                    Ask your contact at the organisation that invited you to send it again. If your invitation has
                    expired, they can issue a new one.
                </p>
            </div>
        </PortalGuestLayout>
    );
}
