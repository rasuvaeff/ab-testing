# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## 0.2.0 — 2026-12-31

- Targeting rule `share` (`ShareRule`): a part of the subjects, and experiments that
  exclude each other when their rules have one salt and ranges that do not overlap.
  Contract v1 is extended with its slot; nothing in it has changed.
- **Breaking:** `TargetingRule::matches()` takes the subject id as the second parameter.
  A rule of your own needs `?string $subjectId` in its signature, and a rule that asks
  another one passes it on.
- **Breaking:** the rule type `share` is built in. A `RuleDecoder` of that type is
  refused: rename it.
- `LazyExperimentProvider`: a provider of many experiments builds only those a request
  asks for.
- Before the first `share` rule goes into a shared source such as a database, update every
  server: 0.1 takes such an experiment for an invalid one.

## 0.1.0 — 2026-12-30

- First version: experiments, deterministic assignment, targeting, sticky
  variants, exposure, conversion and refund events, trackers.
