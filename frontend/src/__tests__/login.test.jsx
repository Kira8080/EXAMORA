import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { MemoryRouter } from 'react-router-dom';
import { vi } from 'vitest';
import Login from '../pages/Login.jsx';

const login = vi.fn();
vi.mock('../auth.jsx', () => ({ useAuth: () => ({ user: null, login }) }));

const setup = () => render(<MemoryRouter><Login /></MemoryRouter>);
describe('Login page', () => {
  beforeEach(() => { login.mockClear(); login.mockImplementation(async () => ({})); });
  it('shows validation errors and does not call the API when empty', async () => {
    setup(); await userEvent.click(screen.getByRole('button', { name: 'Sign in' }));
    expect(await screen.findByText('Email is required')).toBeInTheDocument(); expect(login).not.toHaveBeenCalled();
  });
  it('submits valid credentials', async () => {
    setup();
    await userEvent.type(screen.getByLabelText('Email'), 'admin@examora.local'); await userEvent.type(screen.getByLabelText('Password'), 'Admin12345');
    await userEvent.click(screen.getByRole('button', { name: 'Sign in' })); await waitFor(() => expect(login).toHaveBeenCalledWith('admin@examora.local', 'Admin12345'));
  });
  it('displays the server error message', async () => {
    login.mockImplementation(async () => { throw new Error('Incorrect email or password'); }); setup();
    await userEvent.type(screen.getByLabelText('Email'), 'a@b.co'); await userEvent.type(screen.getByLabelText('Password'), 'wrongpass1');
    await userEvent.click(screen.getByRole('button', { name: 'Sign in' })); expect(await screen.findByRole('alert')).toHaveTextContent('Incorrect email or password');
  });
  it('fills demo credentials with one click', async () => {
    setup(); await userEvent.click(screen.getByText('Demo accounts')); await userEvent.click(screen.getByText(/Staff: doctor@examora.local/));
    expect(screen.getByLabelText('Email')).toHaveValue('doctor@examora.local');
  });
});
