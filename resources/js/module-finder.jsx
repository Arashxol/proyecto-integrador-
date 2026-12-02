import { useEffect, useState } from 'react';
import { createRoot } from 'react-dom/client';

const normalize = (text) => text.normalize('NFD').replace(/\p{Diacritic}/gu, '').toLowerCase();

function ModuleFinder({ links }) {
    const [query, setQuery] = useState('');
    const normalizedQuery = normalize(query.trim());
    const matches = links.filter(({ label }) => normalize(label).includes(normalizedQuery));

    useEffect(() => {
        const input = document.getElementById('module-search');
        input?.focus();
    }, []);

    return (
        <>
            <label className="visually-hidden" htmlFor="module-search">Buscar módulos</label>
            <input
                className="form-control"
                id="module-search"
                type="search"
                placeholder="Buscar módulos"
                value={query}
                onChange={(event) => setQuery(event.target.value)}
            />
            <ul className="module-finder-results">
                {matches.map(({ label, url }) => (
                    <li key={url}><a href={url}>{label}</a></li>
                ))}
            </ul>
            {matches.length === 0 && <p className="small text-muted mb-0 mt-2" role="status">Sin módulos que coincidan.</p>}
        </>
    );
}

const finder = document.querySelector('.module-finder');

if (finder) {
    const toggle = finder.querySelector('button');
    const panel = finder.querySelector('.module-finder-panel');
    const links = Array.from(document.querySelectorAll('#sidebar a.nav-link'), (link) => ({
        label: link.textContent.trim(),
        url: link.href,
    }));
    let root;

    function close({ restoreFocus = false } = {}) {
        if (!root) return;
        root.unmount();
        root = undefined;
        panel.hidden = true;
        toggle.setAttribute('aria-expanded', 'false');
        if (restoreFocus) toggle.focus();
    }

    toggle.addEventListener('click', () => {
        if (root) {
            close();
            return;
        }
        panel.hidden = false;
        toggle.setAttribute('aria-expanded', 'true');
        root = createRoot(panel);
        root.render(<ModuleFinder links={links} />);
    });

    document.addEventListener('click', (event) => {
        if (!finder.contains(event.target)) close();
    });

    finder.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') close({ restoreFocus: true });
    });

    finder.hidden = false;
}
