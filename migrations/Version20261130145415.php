<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261130145415 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE contribution (id INT AUTO_INCREMENT NOT NULL, role VARCHAR(12) NOT NULL, position SMALLINT DEFAULT 0 NOT NULL, edition_id INT NOT NULL, contributor_id INT NOT NULL, UNIQUE INDEX uniq_contribution (edition_id, contributor_id, role), INDEX IDX_EA351E1574281A5E (edition_id), INDEX IDX_EA351E157A19A357 (contributor_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE contributor (id INT AUTO_INCREMENT NOT NULL, name VARCHAR(160) NOT NULL, INDEX idx_contributor_name (name), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE copy (id INT AUTO_INCREMENT NOT NULL, barcode VARCHAR(32) NOT NULL, status VARCHAR(12) NOT NULL, version INT DEFAULT 1 NOT NULL, condition_note VARCHAR(255) DEFAULT NULL, edition_id INT NOT NULL, home_site_id INT NOT NULL, current_site_id INT DEFAULT NULL, UNIQUE INDEX UNIQ_4DBABB8297AE0266 (barcode), INDEX idx_copy_edition_status (edition_id, status), INDEX IDX_4DBABB8274281A5E (edition_id), INDEX IDX_4DBABB82439DDD1E (home_site_id), INDEX IDX_4DBABB825CB093C3 (current_site_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE edition (id INT AUTO_INCREMENT NOT NULL, title VARCHAR(255) NOT NULL, isbn VARCHAR(13) DEFAULT NULL, publisher VARCHAR(160) DEFAULT NULL, publication_year SMALLINT DEFAULT NULL, language VARCHAR(5) NOT NULL, media_type VARCHAR(10) NOT NULL, cover_url VARCHAR(500) DEFAULT NULL, replacement_price_cents INT DEFAULT 0 NOT NULL, work_id INT NOT NULL, UNIQUE INDEX UNIQ_A891181FCC1CF4E6 (isbn), INDEX idx_edition_title (title), INDEX IDX_A891181FBB3453DB (work_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE fine (id INT AUTO_INCREMENT NOT NULL, reason VARCHAR(10) NOT NULL, amount_cents INT NOT NULL, created_at DATETIME NOT NULL, paid_at DATETIME DEFAULT NULL, member_id INT NOT NULL, loan_id INT DEFAULT NULL, INDEX idx_fine_member_paid (member_id, paid_at), INDEX IDX_BEA954927597D3FE (member_id), INDEX IDX_BEA95492CE73868F (loan_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE loan (id INT AUTO_INCREMENT NOT NULL, loaned_at DATETIME NOT NULL, due_at DATETIME NOT NULL, returned_at DATETIME DEFAULT NULL, renewal_count SMALLINT DEFAULT 0 NOT NULL, active_copy_id INT DEFAULT NULL, copy_id INT NOT NULL, member_id INT NOT NULL, loan_site_id INT NOT NULL, return_site_id INT DEFAULT NULL, INDEX idx_loan_member_returned (member_id, returned_at), INDEX idx_loan_due (due_at), UNIQUE INDEX uniq_loan_active_copy (active_copy_id), INDEX IDX_C5D30D03A8752772 (copy_id), INDEX IDX_C5D30D037597D3FE (member_id), INDEX IDX_C5D30D03D8F29832 (loan_site_id), INDEX IDX_C5D30D03E0950499 (return_site_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE membership_plan (id INT AUTO_INCREMENT NOT NULL, name VARCHAR(60) NOT NULL, max_loans SMALLINT NOT NULL, loan_days SMALLINT NOT NULL, max_renewals SMALLINT NOT NULL, max_reservations SMALLINT NOT NULL, late_fee_per_day_cents INT NOT NULL, yearly_price_cents INT NOT NULL, UNIQUE INDEX UNIQ_A6656EB65E237E06 (name), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE reservation (id INT AUTO_INCREMENT NOT NULL, status VARCHAR(10) NOT NULL, created_at DATETIME NOT NULL, ready_at DATETIME DEFAULT NULL, hold_expires_at DATETIME DEFAULT NULL, active_edition_id INT DEFAULT NULL, edition_id INT NOT NULL, member_id INT NOT NULL, pickup_site_id INT NOT NULL, held_copy_id INT DEFAULT NULL, INDEX idx_reservation_queue (edition_id, status, created_at), UNIQUE INDEX uniq_reservation_active (active_edition_id, member_id), INDEX IDX_42C8495574281A5E (edition_id), INDEX IDX_42C849557597D3FE (member_id), INDEX IDX_42C84955999F10EB (pickup_site_id), INDEX IDX_42C84955743CBD3 (held_copy_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE site (id INT AUTO_INCREMENT NOT NULL, code VARCHAR(10) NOT NULL, name VARCHAR(120) NOT NULL, address VARCHAR(255) NOT NULL, UNIQUE INDEX UNIQ_694309E477153098 (code), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE transfer (id INT AUTO_INCREMENT NOT NULL, status VARCHAR(10) NOT NULL, requested_at DATETIME NOT NULL, shipped_at DATETIME DEFAULT NULL, received_at DATETIME DEFAULT NULL, copy_id INT NOT NULL, from_site_id INT NOT NULL, to_site_id INT NOT NULL, reservation_id INT DEFAULT NULL, INDEX idx_transfer_status (status), INDEX IDX_4034A3C0A8752772 (copy_id), INDEX IDX_4034A3C070E3F5E9 (from_site_id), INDEX IDX_4034A3C078252BB3 (to_site_id), INDEX IDX_4034A3C0B83297E7 (reservation_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE `user` (id INT AUTO_INCREMENT NOT NULL, email VARCHAR(180) NOT NULL, roles JSON NOT NULL, password VARCHAR(255) NOT NULL, first_name VARCHAR(80) NOT NULL, last_name VARCHAR(80) NOT NULL, card_number VARCHAR(20) DEFAULT NULL, membership_expires_at DATE DEFAULT NULL, active TINYINT DEFAULT 1 NOT NULL, created_at DATETIME NOT NULL, plan_id INT DEFAULT NULL, home_site_id INT DEFAULT NULL, UNIQUE INDEX UNIQ_8D93D649E7927C74 (email), UNIQUE INDEX UNIQ_8D93D649E4AF4C20 (card_number), INDEX IDX_8D93D649E899029B (plan_id), INDEX IDX_8D93D649439DDD1E (home_site_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE work (id INT AUTO_INCREMENT NOT NULL, title VARCHAR(255) NOT NULL, description LONGTEXT DEFAULT NULL, INDEX idx_work_title (title), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE contribution ADD CONSTRAINT FK_EA351E1574281A5E FOREIGN KEY (edition_id) REFERENCES edition (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE contribution ADD CONSTRAINT FK_EA351E157A19A357 FOREIGN KEY (contributor_id) REFERENCES contributor (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE copy ADD CONSTRAINT FK_4DBABB8274281A5E FOREIGN KEY (edition_id) REFERENCES edition (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE copy ADD CONSTRAINT FK_4DBABB82439DDD1E FOREIGN KEY (home_site_id) REFERENCES site (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE copy ADD CONSTRAINT FK_4DBABB825CB093C3 FOREIGN KEY (current_site_id) REFERENCES site (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE edition ADD CONSTRAINT FK_A891181FBB3453DB FOREIGN KEY (work_id) REFERENCES work (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE fine ADD CONSTRAINT FK_BEA954927597D3FE FOREIGN KEY (member_id) REFERENCES `user` (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE fine ADD CONSTRAINT FK_BEA95492CE73868F FOREIGN KEY (loan_id) REFERENCES loan (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE loan ADD CONSTRAINT FK_C5D30D03A8752772 FOREIGN KEY (copy_id) REFERENCES copy (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE loan ADD CONSTRAINT FK_C5D30D037597D3FE FOREIGN KEY (member_id) REFERENCES `user` (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE loan ADD CONSTRAINT FK_C5D30D03D8F29832 FOREIGN KEY (loan_site_id) REFERENCES site (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE loan ADD CONSTRAINT FK_C5D30D03E0950499 FOREIGN KEY (return_site_id) REFERENCES site (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE reservation ADD CONSTRAINT FK_42C8495574281A5E FOREIGN KEY (edition_id) REFERENCES edition (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE reservation ADD CONSTRAINT FK_42C849557597D3FE FOREIGN KEY (member_id) REFERENCES `user` (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE reservation ADD CONSTRAINT FK_42C84955999F10EB FOREIGN KEY (pickup_site_id) REFERENCES site (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE reservation ADD CONSTRAINT FK_42C84955743CBD3 FOREIGN KEY (held_copy_id) REFERENCES copy (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE transfer ADD CONSTRAINT FK_4034A3C0A8752772 FOREIGN KEY (copy_id) REFERENCES copy (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE transfer ADD CONSTRAINT FK_4034A3C070E3F5E9 FOREIGN KEY (from_site_id) REFERENCES site (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE transfer ADD CONSTRAINT FK_4034A3C078252BB3 FOREIGN KEY (to_site_id) REFERENCES site (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE transfer ADD CONSTRAINT FK_4034A3C0B83297E7 FOREIGN KEY (reservation_id) REFERENCES reservation (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE `user` ADD CONSTRAINT FK_8D93D649E899029B FOREIGN KEY (plan_id) REFERENCES membership_plan (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE `user` ADD CONSTRAINT FK_8D93D649439DDD1E FOREIGN KEY (home_site_id) REFERENCES site (id) ON DELETE SET NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE contribution DROP FOREIGN KEY FK_EA351E1574281A5E');
        $this->addSql('ALTER TABLE contribution DROP FOREIGN KEY FK_EA351E157A19A357');
        $this->addSql('ALTER TABLE copy DROP FOREIGN KEY FK_4DBABB8274281A5E');
        $this->addSql('ALTER TABLE copy DROP FOREIGN KEY FK_4DBABB82439DDD1E');
        $this->addSql('ALTER TABLE copy DROP FOREIGN KEY FK_4DBABB825CB093C3');
        $this->addSql('ALTER TABLE edition DROP FOREIGN KEY FK_A891181FBB3453DB');
        $this->addSql('ALTER TABLE fine DROP FOREIGN KEY FK_BEA954927597D3FE');
        $this->addSql('ALTER TABLE fine DROP FOREIGN KEY FK_BEA95492CE73868F');
        $this->addSql('ALTER TABLE loan DROP FOREIGN KEY FK_C5D30D03A8752772');
        $this->addSql('ALTER TABLE loan DROP FOREIGN KEY FK_C5D30D037597D3FE');
        $this->addSql('ALTER TABLE loan DROP FOREIGN KEY FK_C5D30D03D8F29832');
        $this->addSql('ALTER TABLE loan DROP FOREIGN KEY FK_C5D30D03E0950499');
        $this->addSql('ALTER TABLE reservation DROP FOREIGN KEY FK_42C8495574281A5E');
        $this->addSql('ALTER TABLE reservation DROP FOREIGN KEY FK_42C849557597D3FE');
        $this->addSql('ALTER TABLE reservation DROP FOREIGN KEY FK_42C84955999F10EB');
        $this->addSql('ALTER TABLE reservation DROP FOREIGN KEY FK_42C84955743CBD3');
        $this->addSql('ALTER TABLE transfer DROP FOREIGN KEY FK_4034A3C0A8752772');
        $this->addSql('ALTER TABLE transfer DROP FOREIGN KEY FK_4034A3C070E3F5E9');
        $this->addSql('ALTER TABLE transfer DROP FOREIGN KEY FK_4034A3C078252BB3');
        $this->addSql('ALTER TABLE transfer DROP FOREIGN KEY FK_4034A3C0B83297E7');
        $this->addSql('ALTER TABLE `user` DROP FOREIGN KEY FK_8D93D649E899029B');
        $this->addSql('ALTER TABLE `user` DROP FOREIGN KEY FK_8D93D649439DDD1E');
        $this->addSql('DROP TABLE contribution');
        $this->addSql('DROP TABLE contributor');
        $this->addSql('DROP TABLE copy');
        $this->addSql('DROP TABLE edition');
        $this->addSql('DROP TABLE fine');
        $this->addSql('DROP TABLE loan');
        $this->addSql('DROP TABLE membership_plan');
        $this->addSql('DROP TABLE reservation');
        $this->addSql('DROP TABLE site');
        $this->addSql('DROP TABLE transfer');
        $this->addSql('DROP TABLE `user`');
        $this->addSql('DROP TABLE work');
    }
}
