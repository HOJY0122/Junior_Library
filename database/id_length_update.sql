-- =====================================================
-- ID LENGTH UPDATE
-- Run this once in phpMyAdmin (SQL tab) on library_management.
--
-- Loan, Return, Penalty and Favourite IDs were VARCHAR(5), e.g. L1234,
-- which allows at most 9,999 records each. VARCHAR(10) allows up to
-- L999999999. Existing IDs are kept unchanged.
-- =====================================================

USE library_management;

-- 1. Remove the foreign keys that point to the columns being changed.
ALTER TABLE `Return`  DROP FOREIGN KEY fk_return_loan;
ALTER TABLE Penalty   DROP FOREIGN KEY fk_penalty_return;

-- 2. Make the ID columns longer.
ALTER TABLE Loan           MODIFY loan_id      VARCHAR(10) NOT NULL;
ALTER TABLE `Return`       MODIFY return_id    VARCHAR(10) NOT NULL,
                           MODIFY loan_id      VARCHAR(10) NOT NULL;
ALTER TABLE Penalty        MODIFY penalty_id   VARCHAR(10) NOT NULL,
                           MODIFY return_id    VARCHAR(10) NOT NULL;
ALTER TABLE Favourite_List MODIFY favourite_id VARCHAR(10) NOT NULL;

-- 3. Put the foreign keys back.
ALTER TABLE `Return`
    ADD CONSTRAINT fk_return_loan
    FOREIGN KEY (loan_id) REFERENCES Loan(loan_id);

ALTER TABLE Penalty
    ADD CONSTRAINT fk_penalty_return
    FOREIGN KEY (return_id) REFERENCES `Return`(return_id);
