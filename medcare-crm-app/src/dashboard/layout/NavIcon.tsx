/** Line icons by name. The names are used in navbar.json. */
const ICON_PATHS: Record<string, string> = {
  'layout-dashboard': 'M3 3h7v9H3zM14 3h7v5h-7zM14 12h7v9h-7zM3 16h7v5H3z',
  users:
    'M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM23 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75',
  calendar: 'M3 4h18v18H3zM16 2v4M8 2v4M3 10h18',
  receipt: 'M5 2h14v20l-3-2-2 2-2-2-2 2-2-2-3 2zM9 7h6M9 11h6M9 15h4',
  chart: 'M3 3v18h18M7 16v-5M12 16V8M17 16v-9',
};

interface NavIconProps {
  name?: string;
}

export function NavIcon({ name }: NavIconProps) {
  const path = name === undefined ? undefined : ICON_PATHS[name];
  if (path === undefined) {
    return <span className="nav-icon" aria-hidden="true" />;
  }
  return (
    <svg className="nav-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false">
      <path d={path} />
    </svg>
  );
}
