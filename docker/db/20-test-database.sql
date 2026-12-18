-- Runs once, when the database volume is created. The tests use their own
-- database, so running them never touches your data.
CREATE DATABASE lintas_test;
\connect lintas_test
CREATE EXTENSION IF NOT EXISTS postgis;
