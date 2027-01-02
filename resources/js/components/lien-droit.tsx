import { Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { useDroits } from '@/hooks/use-droits';

/**
 * Lien vers un écran d'écriture. Sans le droit, le contenu reste lisible mais
 * n'est plus cliquable ; avec `masquer`, le lien (un bouton) disparaît.
 */
export function LienDroit({
    droit,
    href,
    className,
    masquer = false,
    children,
}: {
    droit: string;
    href: string;
    className?: string;
    masquer?: boolean;
    children: ReactNode;
}) {
    const peut = useDroits();

    if (peut(droit)) {
        return (
            <Link href={href} className={className}>
                {children}
            </Link>
        );
    }

    return masquer ? null : <span className={className}>{children}</span>;
}
