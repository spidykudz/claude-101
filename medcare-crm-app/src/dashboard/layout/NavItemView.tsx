import { useState } from 'react';
import { NavLink, useLocation } from 'react-router';
import { cx } from '../lib/cx';
import { containsPath, type NavItem } from '../navigation/navigation';
import { NavIcon } from './NavIcon';

interface NavItemViewProps {
  item: NavItem;
  depth: number;
}

/** One navbar.json entry: a link when it has a path, a collapsible group when it has children. */
export function NavItemView({ item, depth }: NavItemViewProps) {
  const { pathname } = useLocation();
  const [open, setOpen] = useState(() => containsPath(item, pathname));
  const children = item.children ?? [];

  if (children.length === 0 && item.path !== undefined) {
    return (
      <NavLink
        to={item.path}
        end
        className={({ isActive }) => cx('nav-link', depth > 0 && 'nav-link-sub', isActive && 'active')}
      >
        {depth === 0 && <NavIcon name={item.icon} />}
        <span>{item.label}</span>
      </NavLink>
    );
  }

  return (
    <div className="nav-group">
      <button
        type="button"
        className="nav-toggle"
        aria-expanded={open}
        onClick={() => setOpen((value) => !value)}
      >
        <NavIcon name={item.icon} />
        <span>{item.label}</span>
        <span className="nav-caret" aria-hidden="true">
          {open ? '▴' : '▾'}
        </span>
      </button>
      {open && (
        <div className="nav-children">
          {children.map((child) => (
            <NavItemView key={child.id} item={child} depth={depth + 1} />
          ))}
        </div>
      )}
    </div>
  );
}
