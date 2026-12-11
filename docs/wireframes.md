# Low-fidelity wireframes (desktop 1440 px; mobile stacks vertically, tables become cards)

## Login
```
+--------------------------------------------+
|                 EXAMORA                    |
|           Sign in to your account          |
|  Email     [______________________]        |
|  Password  [______________________]        |
|            [      Sign in         ]        |
|        New here? Create an account         |
|  > Demo accounts                           |
+--------------------------------------------+
```
## Staff dashboard
```
+-------+--------------------------------------------------------------+
| NAV   | Welcome, Layla                              [+ New exam]     |
| Dash  | [Students][Exams][Graded][Avg score][Pass rate]  <- stat cards|
| Exams | +------------------------+ +-------------------------------+ |
| Course| | Score distribution     | | Average score by month        | |
| Report| |  ▇ ▇▇ ▇▇▇ ▇▇ ▇         | |      /\/\____/               | |
| Notif | +------------------------+ +-------------------------------+ |
|       | Exam performance:  title | attempts | average                |
+-------+--------------------------------------------------------------+
```
## Exams list (server-side pagination)
```
| Search [____]  Status [All v]  Course [All v]  Sort [Newest v]       |
| Title            Course  Date  Dur  Marks  Status   [Edit][Results][Publish][Delete] |
| ...                                                                  |
|                 ‹ Prev   Page 1 of 3 · 25 results   Next ›          |
```
## Exam editor
```
| Exam details: Title, Course, Opens at, Duration, Pass mark, Status   |
| Questions (3 · 5 marks)                                              |
|  +- Question 1 ------------------------------ [Remove] -+            |
|  | Type [MCQ v]  Marks [2]                               |            |
|  | Question [__________________________]                 |            |
|  | (•) Option A  ( ) Option B  ( ) Option C  [+ option]  |            |
|  +--------------------------------------------------------+           |
|  [+ Add question]                     [Save draft] [Save & publish]  |
```
## Taking an exam
```
| Graph Algorithms — Midterm        ⏱ 41:12          [Submit]         |
| 3/5 answered · All changes saved                                     |
| +--+  +--------------------------------------------------------+     |
| |1 |  | Question 2 of 5 · 2 marks                              |     |
| |2*|  | Time complexity of BFS ...?                            |     |
| |3 |  |  ( ) O(V)   (•) O(V+E)   ( ) O(E)   ( ) O(V*E)         |     |
| +--+  |  [‹ Previous]                         [Next ›]         |     |
|       +--------------------------------------------------------+     |
```
## Result review
```
| Score 6 / 8   75%  [Passed]                                          |
| Q1 ✔ 2/2 ... Your answer / Correct answer                            |
| Q2 ✘ 0/2 ... Your answer: O(V)   Correct answer: O(V + E)           |
```
## Admin → Users
```
| Search [____] Role [All v] Status [All v]            [+ Add user]    |
| Name / email      Role [v]   Status   Last login   [Deactivate]      |
```
## Mobile (375 px)
```
[☰] EXAMORA        🔔 (avatar)
+--------------------------+
| Exam title               |
| Course       CS-301      |
| Date         Dec 13      |
| Status       published   |
| [Start]                  |
+--------------------------+
```
