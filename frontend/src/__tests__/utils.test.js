import { blankQuestion, fmtDuration, parseTs, questionPayload, validateQuestion, validators } from '../utils.js';

describe('utils', () => {
  it('parses Postgres timestamps (space separator, short offset)', () => {
    expect(parseTs('2026-12-13 22:30:35+00').toISOString()).toBe('2026-12-13T22:30:35.000Z');
    expect(parseTs(null)).toBeNull(); expect(parseTs('garbage')).toBeNull();
  });
  it('formats the countdown timer', () => { expect(fmtDuration(125)).toBe('02:05'); expect(fmtDuration(-4)).toBe('00:00'); });
  it('validates email and password like the server', () => {
    expect(validators.email('a@b.co')).toBe(''); expect(validators.email('nope')).not.toBe('');
    expect(validators.password('abc12345')).toBe(''); expect(validators.password('short1')).not.toBe(''); expect(validators.password('onlyletters')).not.toBe('');
  });
  it('validates range fields', () => { const v = validators.range('Duration', 1, 600); expect(v(30)).toBe(''); expect(v(0)).toMatch(/1–600/); expect(v('x')).not.toBe(''); });
  it('validates questions per type', () => {
    expect(validateQuestion(blankQuestion('mcq'))).toHaveProperty('prompt');
    const ok = { question_type: 'mcq', prompt: 'Q', marks: 1, options: ['a', 'b', '', ''], correct_answer: '1' };
    expect(validateQuestion(ok)).toEqual({});
    expect(validateQuestion({ ...ok, correct_answer: '3' })).toHaveProperty('correct_answer');
    expect(validateQuestion({ question_type: 'true_false', prompt: 'Q', marks: 1, options: [], correct_answer: '' })).toHaveProperty('correct_answer');
    expect(validateQuestion({ question_type: 'short_answer', prompt: 'Q', marks: 1, options: [], correct_answer: 'x' })).toEqual({});
  });
  it('drops empty options and remaps the correct index for the API', () => {
    const p = questionPayload({ question_type: 'mcq', prompt: 'Q', marks: '2', options: ['', 'x', '', 'y'], correct_answer: '3' });
    expect(p.options).toEqual(['x', 'y']); expect(p.correct_answer).toBe('1'); expect(p.marks).toBe(2);
  });
});
