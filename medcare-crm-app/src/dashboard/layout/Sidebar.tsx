import { navbar } from '../navigation/navigation';
import { NavItemView } from './NavItemView';

/** Brand row and the menu, built from navbar.json. */
export function Sidebar() {
  return (
    <aside className="sidebar">
      <div className="brand">
        <span className="brand-mark" aria-hidden="true" />
        <div>
          <strong className="brand-name">MedCare</strong>
          <span className="brand-sub">CRM</span>
        </div>
      </div>

      <nav aria-label="Main navigation">
        {navbar.sections.map((section) => (
          <div className="nav-section" key={section.id}>
            <p className="nav-section-title">{section.title}</p>
            {section.items.map((item) => (
              <NavItemView key={item.id} item={item} depth={0} />
            ))}
          </div>
        ))}
      </nav>
    </aside>
  );
}
