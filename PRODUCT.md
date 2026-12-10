# Product

<!-- impeccable:product-schema 1 -->

## Platform

web

## Stack

Symfony 7.4 LTS, PostgreSQL and React with TypeScript. The first release is a locally runnable portfolio demonstration.

## Users

- An ophthalmologist reviews a patient's chart and records, signs, or amends an examination.
- A registrar looks up patient demographics without opening the clinical record.
- An engineering reviewer evaluates the workflow, authorization rules, and reproducibility.

## Product Purpose

Demonstrate the patient-chart workflow within an eye clinic, from selecting a patient through documenting an examination of both eyes and maintaining a traceable history.

## Capabilities and Constraints

- Only a patient's assigned clinician can read or write their exam records. Registrars can read demographics.
- Signed exams remain intact. A correction records its author, time, reason, and corrected measurements separately.
- All fixture data is synthetic. This repository is a reference implementation, not a deployed clinical system, medical decision tool, or production-ready EHR.
