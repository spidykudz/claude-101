import navbarConfig from '../navbar.json';

/** One entry of navbar.json. An entry with `children` is a group; an entry with `path` is a link. */
export interface NavItem {
  id: string;
  label: string;
  icon?: string;
  path?: string;
  children?: NavItem[];
}

export interface NavSection {
  id: string;
  title: string;
  items: NavItem[];
}

export interface NavConfig {
  sections: NavSection[];
}

/** The menu. Add sections and items in navbar.json; no component needs to change. */
export const navbar: NavConfig = navbarConfig;

/** True when the item, or one of its children, links to `pathname`. */
export function containsPath(item: NavItem, pathname: string): boolean {
  return item.path === pathname || (item.children ?? []).some((child) => containsPath(child, pathname));
}

/** Finds the menu entry that links to `pathname` (used for the breadcrumb). */
export function findItemByPath(pathname: string): NavItem | undefined {
  const search = (items: NavItem[]): NavItem | undefined => {
    for (const item of items) {
      if (item.path === pathname) {
        return item;
      }
      const match = search(item.children ?? []);
      if (match) {
        return match;
      }
    }
    return undefined;
  };

  return search(navbar.sections.flatMap((section) => section.items));
}
