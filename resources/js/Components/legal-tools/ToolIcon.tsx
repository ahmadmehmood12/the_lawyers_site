import {
    Baby, BookA, Calculator, DoorOpen, FileX, Gavel, Gem, GitFork, HandCoins, Hourglass, House, Landmark, Library, MailWarning, Map, Percent, Ruler, Scale, Split, Stamp, Users, type LucideIcon,
} from 'lucide-react';

/** Icon names sent by the server (LegalTool::icon, guide icons, categories) mapped to lucide icons. */
const icons: Record<string, LucideIcon> = {
    baby: Baby, 'book-a': BookA, calculator: Calculator, 'door-open': DoorOpen, 'file-x': FileX, gavel: Gavel, gem: Gem, 'git-fork': GitFork,
    'hand-coins': HandCoins, hourglass: Hourglass, house: House, home: House, landmark: Landmark, library: Library, 'mail-warning': MailWarning,
    map: Map, percent: Percent, ruler: Ruler, scale: Scale, split: Split, stamp: Stamp, users: Users,
};

export function ToolIcon({ name, className = 'size-5' }: { name: string | null | undefined; className?: string }) {
    const Icon = icons[name ?? ''] ?? Calculator;
    return <Icon className={className} aria-hidden />;
}
