-- ============================================================
-- DSS Backend — Database Schema (MySQL 5.7+ / MariaDB 10.3+)
-- Database: dss (phpMyAdmin / XAMPP)
-- ------------------------------------------------------------
-- Tables:
--   * students          — student profiles (3rd-year ISIL, U. Guelma)
--   * specializations   — predefined (P1–P4) and custom alternatives
--   * criteria          — six official criteria with editable weights
--   * evaluations       — score matrices (per student)
--   * evaluation_scores — normalised 4 x 6 score grid per evaluation
--   * activities        — audit log surfaced on the dashboard
-- ============================================================

CREATE DATABASE IF NOT EXISTS dss CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE dss;

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS evaluation_scores;
DROP TABLE IF EXISTS evaluations;
DROP TABLE IF EXISTS activities;
DROP TABLE IF EXISTS criteria;
DROP TABLE IF EXISTS specializations;
DROP TABLE IF EXISTS students;

CREATE TABLE students (
  id            VARCHAR(20)  NOT NULL,
  student_id    VARCHAR(20)  NOT NULL,
  full_name     VARCHAR(160) NOT NULL,
  email         VARCHAR(160) NOT NULL,
  program       VARCHAR(80)  NOT NULL DEFAULT '',
  level         VARCHAR(40)  NOT NULL DEFAULT '',
  average       DECIMAL(4,2) NOT NULL DEFAULT 0.00,
  status        ENUM('active','inactive') NOT NULL DEFAULT 'active',
  active        TINYINT(1)   NOT NULL DEFAULT 1,
  created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_students_student_id (student_id),
  KEY ix_students_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE specializations (
  id            VARCHAR(16)  NOT NULL,
  code          VARCHAR(16)  NOT NULL,
  name          VARCHAR(120) NOT NULL,
  description   TEXT,
  icon          VARCHAR(40)  NOT NULL DEFAULT 'layers',
  color         VARCHAR(16)  NOT NULL DEFAULT '#2563eb',
  predefined    TINYINT(1)   NOT NULL DEFAULT 0,
  active        TINYINT(1)   NOT NULL DEFAULT 1,
  created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_specializations_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE criteria (
  id            VARCHAR(16)   NOT NULL,
  code          VARCHAR(16)   NOT NULL,
  name          VARCHAR(160)  NOT NULL,
  type          ENUM('maximize','minimize') NOT NULL DEFAULT 'maximize',
  weight        DECIMAL(5,4)  NOT NULL DEFAULT 0.0000,
  description   TEXT,
  created_at    DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_criteria_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE evaluations (
  id            VARCHAR(24)  NOT NULL,
  student_id    VARCHAR(20)  NOT NULL,
  label         VARCHAR(200) NOT NULL DEFAULT '',
  status        ENUM('draft','saved','calculated') NOT NULL DEFAULT 'saved',
  created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY ix_evaluations_student (student_id),
  CONSTRAINT fk_evaluations_student
    FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE evaluation_scores (
  evaluation_id  VARCHAR(24) NOT NULL,
  spec_id        VARCHAR(16) NOT NULL,
  crit_id        VARCHAR(16) NOT NULL,
  score          DECIMAL(4,2) NOT NULL,
  PRIMARY KEY (evaluation_id, spec_id, crit_id),
  KEY ix_eval_scores_spec (spec_id),
  KEY ix_eval_scores_crit (crit_id),
  CONSTRAINT fk_scores_evaluation
    FOREIGN KEY (evaluation_id) REFERENCES evaluations(id) ON DELETE CASCADE,
  CONSTRAINT fk_scores_spec
    FOREIGN KEY (spec_id) REFERENCES specializations(id) ON DELETE CASCADE,
  CONSTRAINT fk_scores_crit
    FOREIGN KEY (crit_id) REFERENCES criteria(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE activities (
  id            VARCHAR(24) NOT NULL,
  type          VARCHAR(40) NOT NULL DEFAULT 'general',
  text          TEXT        NOT NULL,
  created_at    DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY ix_activities_type (type),
  KEY ix_activities_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;

-- ============================================================
-- Default / official data (matches frontend defaults exactly)
-- ============================================================

INSERT INTO specializations (id, code, name, description, icon, color, predefined) VALUES
  ('P1', 'P1', 'Artificial Intelligence',
      'Machine learning, deep learning, natural language processing and intelligent systems design.',
      'sparkles', '#2563eb', 1),
  ('P2', 'P2', 'Cybersecurity',
      'Network security, cryptography, penetration testing and digital threat protection.',
      'shield',   '#7c3aed', 1),
  ('P3', 'P3', 'Data Science',
      'Data analysis, statistics, data engineering, visualization and predictive modeling.',
      'database', '#0891b2', 1),
  ('P4', 'P4', 'Information Systems and Software Engineering',
      'Software architecture, requirements engineering, databases and enterprise information systems.',
      'code',     '#ea580c', 1);

INSERT INTO criteria (id, code, name, type, weight, description) VALUES
  ('C1', 'C1', 'Programming',                                    'maximize', 0.2000, 'Programming and algorithmic skills required by the specialization.'),
  ('C2', 'C2', 'Mathematics',                                    'maximize', 0.1500, 'Mathematical and quantitative foundation of the specialization.'),
  ('C3', 'C3', 'Alignment with Student''s Competencies',        'maximize', 0.2000, 'Fit between the student''s current skills and the specialization.'),
  ('C4', 'C4', 'Career Opportunities',                           'maximize', 0.2000, 'Professional and employment outlook after graduation.'),
  ('C5', 'C5', 'Difficulty',                                     'minimize', 0.1000, 'Perceived difficulty — LOWER scores are preferred (minimized).'),
  ('C6', 'C6', 'Personal Interest',                              'maximize', 0.1500, 'Student''s personal interest and motivation.');

INSERT INTO students (id, student_id, full_name, email, program, level, average, status) VALUES
  ('S001','S001','Amelia Chen',     'amelia.chen@univ-guelma.dz',    'Computer Science',  'Licence 3', 17.25, 'active'),
  ('S002','S002','Karim Benali',    'karim.benali@univ-guelma.dz',   'Software Engineering','Licence 3', 15.80, 'active'),
  ('S003','S003','Sofia Martins',   'sofia.martins@univ-guelma.dz',  'Information Systems','Licence 3', 16.40, 'active'),
  ('S004','S004','Yacine Brahimi',  'yacine.brahimi@univ-guelma.dz', 'Computer Science',  'Licence 3', 14.20, 'active'),
  ('S005','S005','Lina Haddad',     'lina.haddad@univ-guelma.dz',    'Software Engineering','Licence 3', 18.10, 'active'),
  ('S006','S006','Omar Zerrouki',   'omar.zerrouki@univ-guelma.dz',  'Information Systems','Licence 3', 13.75, 'active'),
  ('S007','S007','Nour El Idrissi', 'nour.elidrissi@univ-guelma.dz', 'Computer Science',  'Licence 3', 16.90, 'active'),
  ('S008','S008','Malik Bouzid',    'malik.bouzid@univ-guelma.dz',   'Software Engineering','Licence 3', 12.60, 'inactive');

INSERT INTO evaluations (id, student_id, label, status, created_at) VALUES
  ('E-1001','S001','Sample evaluation — Amelia Chen','saved',  DATE_SUB(NOW(), INTERVAL 8 DAY)),
  ('E-1002','S002','Sample evaluation — Karim Benali','saved', DATE_SUB(NOW(), INTERVAL 5 DAY)),
  ('E-1003','S005','Sample evaluation — Lina Haddad','saved',  DATE_SUB(NOW(), INTERVAL 2 DAY));

INSERT INTO evaluation_scores (evaluation_id, spec_id, crit_id, score) VALUES
  ('E-1001','P1','C1',9),('E-1001','P1','C2',8),('E-1001','P1','C3',9),('E-1001','P1','C4',9),('E-1001','P1','C5',5),('E-1001','P1','C6',9),
  ('E-1001','P2','C1',7),('E-1001','P2','C2',6),('E-1001','P2','C3',7),('E-1001','P2','C4',9),('E-1001','P2','C5',7),('E-1001','P2','C6',7),
  ('E-1001','P3','C1',8),('E-1001','P3','C2',9),('E-1001','P3','C3',8),('E-1001','P3','C4',8),('E-1001','P3','C5',4),('E-1001','P3','C6',8),
  ('E-1001','P4','C1',8),('E-1001','P4','C2',6),('E-1001','P4','C3',9),('E-1001','P4','C4',8),('E-1001','P4','C5',3),('E-1001','P4','C6',6),
  ('E-1002','P1','C1',7),('E-1002','P1','C2',7),('E-1002','P1','C3',6),('E-1002','P1','C4',8),('E-1002','P1','C5',6),('E-1002','P1','C6',6),
  ('E-1002','P2','C1',8),('E-1002','P2','C2',6),('E-1002','P2','C3',9),('E-1002','P2','C4',9),('E-1002','P2','C5',5),('E-1002','P2','C6',9),
  ('E-1002','P3','C1',8),('E-1002','P3','C2',8),('E-1002','P3','C3',7),('E-1002','P3','C4',8),('E-1002','P3','C5',7),('E-1002','P3','C6',7),
  ('E-1002','P4','C1',9),('E-1002','P4','C2',5),('E-1002','P4','C3',9),('E-1002','P4','C4',8),('E-1002','P4','C5',4),('E-1002','P4','C6',8),
  ('E-1003','P1','C1',8),('E-1003','P1','C2',8),('E-1003','P1','C3',8),('E-1003','P1','C4',8),('E-1003','P1','C5',6),('E-1003','P1','C6',8),
  ('E-1003','P2','C1',6),('E-1003','P2','C2',7),('E-1003','P2','C3',7),('E-1003','P2','C4',8),('E-1003','P2','C5',5),('E-1003','P2','C6',7),
  ('E-1003','P3','C1',8),('E-1003','P3','C2',8),('E-1003','P3','C3',8),('E-1003','P3','C4',8),('E-1003','P3','C5',6),('E-1003','P3','C6',8),
  ('E-1003','P4','C1',7),('E-1003','P4','C2',6),('E-1003','P4','C3',8),('E-1003','P4','C4',7),('E-1003','P4','C5',4),('E-1003','P4','C6',6);

INSERT INTO activities (id, type, text, created_at) VALUES
  ('A1','evaluation','Sample evaluation saved for <strong>Lina Haddad</strong>',     DATE_SUB(NOW(), INTERVAL 2 DAY)),
  ('A2','criteria',  'Criteria weights aligned with the <strong>official WSM configuration</strong>', DATE_SUB(NOW(), INTERVAL 6 DAY)),
  ('A3','student',   'Student record created for <strong>Amelia Chen</strong>',       DATE_SUB(NOW(), INTERVAL 9 DAY));
