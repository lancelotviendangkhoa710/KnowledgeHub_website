import { strict as assert } from 'node:assert';
import { test } from 'node:test';
import { companionLoginRedirect } from '../src/lib/companionNavigation.ts';

test('guest roadmap CTA preserves intent through login', () => {
  const destination = new URLSearchParams(companionLoginRedirect('?roadmap=1').split('?')[1]).get('redirect');
  assert.equal(destination, '/ai/companion?roadmap=1');
});

test('redirect only preserves supported companion intents', () => {
  for (const query of ['?redirect=https://example.test', '?roadmap=other', '?mode=anything']) {
    assert.equal(companionLoginRedirect(query), '/login?redirect=%2Fai%2Fcompanion');
  }
  assert.equal(companionLoginRedirect('?mode=notebook'), '/login?redirect=%2Fai%2Fcompanion%3Fmode%3Dnotebook');
});
