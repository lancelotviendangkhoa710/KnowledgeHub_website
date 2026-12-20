'use client';

import { useState } from 'react';
import Link from 'next/link';
import { courseQuizClient, type PublishedQuiz, type QuizResult } from '@/lib/courseQuizClient';
import styles from './courseQuiz.module.css';

export default function CourseQuiz({ articleId, quiz, signedIn, onPassed }: {
  articleId: string; quiz: PublishedQuiz; signedIn: boolean; onPassed: () => void;
}) {
  const [answers, setAnswers] = useState<Record<string, string>>({});
  const [result, setResult] = useState<QuizResult | null>(null);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  async function submit() {
    if (busy || Object.keys(answers).length !== quiz.questions.length) return;
    setBusy(true); setError(null);
    try {
      const response = await courseQuizClient.submit(articleId, answers);
      setResult(response.data);
      if (response.data.ever_passed) onPassed();
    } catch {
      setError('Chưa nộp được bài. Vui lòng thử lại.');
    } finally { setBusy(false); }
  }

  return <section className={styles.quiz} aria-labelledby="course-quiz-title">
    <h2 id="course-quiz-title">Bài trắc nghiệm cuối khóa</h2>
    <p>Trả lời đúng hơn 70% để có thể đánh dấu hoàn thành khóa học. Bạn được làm lại.</p>
    {quiz.passed && <p className={styles.passed}>Bạn đã từng đạt bài trắc nghiệm này.</p>}
    {quiz.questions.map((question, index) => {
      const review = result?.review.find(item => item.question_id === question.id);
      return <fieldset className={styles.question} key={question.id}>
        <legend>{index + 1}. {question.prompt}</legend>
        {question.options.map(option => <label className={styles.option} key={option.id}>
          <input type="radio" name={`quiz-${question.id}`} value={option.id}
            checked={answers[question.id] === option.id}
            onChange={() => { setAnswers(previous => ({ ...previous, [question.id]: option.id })); setResult(null); }} />
          {option.body}
        </label>)}
        {review && <p className={review.is_correct ? styles.passed : styles.error}>
          {review.is_correct ? 'Đúng.' : `Chưa đúng. Đáp án: ${question.options.find(option => option.id === review.correct_option_id)?.body ?? ''}.`}
          {' '}{review.explanation}
        </p>}
      </fieldset>;
    })}
    {result && <p role="status" className={result.passed ? styles.passed : styles.error}>
      Bạn đúng {result.correct_count}/{result.question_count} câu. {result.passed ? 'Đã đạt.' : 'Chưa đạt, bạn có thể làm lại.'}
    </p>}
    {error && <p role="alert" className={styles.error}>{error}</p>}
    {signedIn ? <button className={styles.button} type="button" onClick={() => void submit()}
      disabled={busy || Object.keys(answers).length !== quiz.questions.length}>{busy ? 'Đang chấm…' : 'Nộp bài'}</button>
      : <Link href={`/login?redirect=/courses/${encodeURIComponent(articleId)}`}>Đăng nhập để làm bài</Link>}
  </section>;
}
