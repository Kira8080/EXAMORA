import { render, screen, fireEvent } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { MemoryRouter, Route, Routes } from 'react-router-dom';
import { vi } from 'vitest';
import { Confirm, Pagination, TextField } from '../ui.jsx';
import { ProtectedRoute, AuthProvider } from '../auth.jsx';

vi.mock('../api.js', () => ({ get: vi.fn(), post: vi.fn(), onUnauthorized: () => () => {}, resetCsrf: () => {} }));
import { get, post } from '../api.js';

const wrap = (user, roles, path = '/secret') => {
  get.mockImplementation(() => (user ? Promise.resolve({ user }) : Promise.reject(new Error('401'))));
  return render(
    <MemoryRouter initialEntries={[path]}><AuthProvider><Routes>
      <Route path="/login" element={<p>login page</p>} /><Route path="/" element={<p>home page</p>} />
      <Route element={<ProtectedRoute roles={roles} />}><Route path="/secret" element={<p>secret page</p>} /></Route>
    </Routes></AuthProvider></MemoryRouter>);
};

describe('ProtectedRoute', () => {
  it('redirects anonymous visitors to /login', async () => { wrap(null); expect(await screen.findByText('login page')).toBeInTheDocument(); });
  it('renders the page for authenticated users', async () => { wrap({ id: 1, role: 'student' }); expect(await screen.findByText('secret page')).toBeInTheDocument(); });
  it('blocks users without the required role', async () => { wrap({ id: 1, role: 'student' }, ['admin']); expect(await screen.findByText('home page')).toBeInTheDocument(); });
  it('allows the required role', async () => { wrap({ id: 1, role: 'admin' }, ['admin']); expect(await screen.findByText('secret page')).toBeInTheDocument(); });
});

describe('Pagination', () => {
  it('navigates between pages and disables the edges', async () => {
    const onPage = vi.fn(); render(<Pagination meta={{ page: 1, pages: 3, total: 25, per_page: 10 }} onPage={onPage} />);
    expect(screen.getByLabelText('Previous page')).toBeDisabled();
    await userEvent.click(screen.getByLabelText('Next page')); expect(onPage).toHaveBeenCalledWith(2);
  });
  it('shows only a count when there is a single page', () => {
    render(<Pagination meta={{ page: 1, pages: 1, total: 4, per_page: 10 }} onPage={() => {}} />);
    expect(screen.queryByLabelText('Next page')).toBeNull(); expect(screen.getByText('4 results')).toBeInTheDocument();
  });
});

describe('TextField live validation', () => {
  it('shows an accessible error after blur and links it to the input', async () => {
    const Demo = () => { const [v, setV] = (require('react')).useState(''); return <TextField label="Email" value={v} onChange={setV} validate={(x) => (x.includes('@') ? '' : 'Enter a valid email')} />; };
    render(<Demo />); const input = screen.getByLabelText('Email');
    expect(screen.queryByRole('alert')).toBeNull(); fireEvent.blur(input);
    expect(screen.getByRole('alert')).toHaveTextContent('Enter a valid email'); expect(input).toHaveAttribute('aria-invalid', 'true');
    await userEvent.type(input, 'a@b.co'); expect(screen.queryByRole('alert')).toBeNull();
  });
});

describe('Confirm dialog', () => {
  it('confirms, cancels and closes on Escape', async () => {
    const onConfirm = vi.fn(); const onClose = vi.fn();
    render(<Confirm title="Delete?" message="Sure?" confirmLabel="Delete" onConfirm={onConfirm} onClose={onClose} />);
    expect(screen.getByRole('dialog', { name: 'Delete?' })).toBeInTheDocument();
    await userEvent.click(screen.getByText('Delete')); expect(onConfirm).toHaveBeenCalled();
    fireEvent.keyDown(document, { key: 'Escape' }); expect(onClose).toHaveBeenCalled();
  });
});

describe('Modal keyboard handling', () => {
  it('traps Tab inside the dialog (wraps from last to first and back)', async () => {
    render(<Confirm title="Delete?" message="Sure?" confirmLabel="Delete" onConfirm={() => {}} onClose={() => {}} />);
    const cancel = screen.getByText('Cancel'); const del = screen.getByText('Delete');
    del.focus(); await userEvent.tab(); expect(cancel).toHaveFocus();
    await userEvent.tab({ shift: true }); expect(del).toHaveFocus();
  });
});
