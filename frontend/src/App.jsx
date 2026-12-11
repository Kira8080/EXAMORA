import { lazy, Suspense } from 'react';
import { Route, Routes } from 'react-router-dom';
import { ProtectedRoute } from './auth.jsx';
import Layout from './Layout.jsx';
import Login from './pages/Login.jsx';
import Register from './pages/Register.jsx';
import NotFound from './pages/NotFound.jsx';
import { Spinner } from './ui.jsx';

const Dashboard = lazy(() => import('./pages/Dashboard.jsx'));
const Exams = lazy(() => import('./pages/Exams.jsx'));
const ExamEditor = lazy(() => import('./pages/ExamEditor.jsx'));
const ExamResults = lazy(() => import('./pages/ExamResults.jsx'));
const TakeExam = lazy(() => import('./pages/TakeExam.jsx'));
const AttemptReview = lazy(() => import('./pages/AttemptReview.jsx'));
const MyResults = lazy(() => import('./pages/MyResults.jsx'));
const Courses = lazy(() => import('./pages/Courses.jsx'));
const Users = lazy(() => import('./pages/Users.jsx'));
const Reports = lazy(() => import('./pages/Reports.jsx'));
const Notifications = lazy(() => import('./pages/Notifications.jsx'));
const Profile = lazy(() => import('./pages/Profile.jsx'));

export default function App() {
  return (
    <Suspense fallback={<Spinner />}>
      <Routes>
        <Route path="/login" element={<Login />} />
        <Route path="/register" element={<Register />} />
        <Route element={<ProtectedRoute />}>
          <Route element={<Layout />}>
            <Route index element={<Dashboard />} />
            <Route path="exams" element={<Exams />} />
            <Route path="attempts/:id" element={<AttemptReview />} />
            <Route path="courses" element={<Courses />} />
            <Route path="notifications" element={<Notifications />} />
            <Route path="profile" element={<Profile />} />
            <Route element={<ProtectedRoute roles={['student']} />}>
              <Route path="exams/:id/take" element={<TakeExam />} />
              <Route path="results" element={<MyResults />} />
            </Route>
            <Route element={<ProtectedRoute roles={['admin', 'staff']} />}>
              <Route path="exams/new" element={<ExamEditor />} />
              <Route path="exams/:id/edit" element={<ExamEditor />} />
              <Route path="exams/:id/results" element={<ExamResults />} />
              <Route path="reports" element={<Reports />} />
            </Route>
            <Route element={<ProtectedRoute roles={['admin']} />}>
              <Route path="users" element={<Users />} />
            </Route>
            <Route path="*" element={<NotFound />} />
          </Route>
        </Route>
        <Route path="*" element={<NotFound standalone />} />
      </Routes>
    </Suspense>
  );
}
