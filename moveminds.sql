-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1:3306
-- Tempo de geração: 06/10/2025 às 18:50
-- Versão do servidor: 8.3.0
-- Versão do PHP: 8.3.6

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Banco de dados: `moveminds`
--

-- --------------------------------------------------------

--
-- Estrutura para tabela `challenges`
--

DROP TABLE IF EXISTS `challenges`;
CREATE TABLE IF NOT EXISTS `challenges` (
  `id` int NOT NULL AUTO_INCREMENT,
  `user_id` int NOT NULL,
  `name` varchar(255) NOT NULL,
  `type` varchar(50) NOT NULL,
  `target` float NOT NULL,
  `current` float NOT NULL DEFAULT '0',
  `status` varchar(20) NOT NULL DEFAULT 'in-progress',
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`)
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Despejando dados para a tabela `challenges`
--

INSERT INTO `challenges` (`id`, `user_id`, `name`, `type`, `target`, `current`, `status`) VALUES
(2, 1, 'Treino de Costas', 'gym', 50, 50, 'completed'),
(4, 1, '1', 'gym', 1, 0, 'in-progress');

-- --------------------------------------------------------

--
-- Estrutura para tabela `configuracoes`
--

DROP TABLE IF EXISTS `configuracoes`;
CREATE TABLE IF NOT EXISTS `configuracoes` (
  `id` int NOT NULL AUTO_INCREMENT,
  `chave` varchar(50) NOT NULL,
  `valor` varchar(50) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `chave` (`chave`)
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Despejando dados para a tabela `configuracoes`
--

INSERT INTO `configuracoes` (`id`, `chave`, `valor`) VALUES
(1, 'tema_app', 'claro'),
(2, 'notificacoes_push', 'ativo'),
(3, 'unidade_medida', 'metrico');

-- --------------------------------------------------------

--
-- Estrutura para tabela `friends`
--

DROP TABLE IF EXISTS `friends`;
CREATE TABLE IF NOT EXISTS `friends` (
  `id` int NOT NULL AUTO_INCREMENT,
  `user_one_id` int NOT NULL,
  `user_two_id` int NOT NULL,
  `status` enum('pending','accepted','declined','blocked') NOT NULL DEFAULT 'pending',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_friendship` (`user_one_id`,`user_two_id`),
  KEY `user_one_id` (`user_one_id`),
  KEY `user_two_id` (`user_two_id`)
) ENGINE=InnoDB AUTO_INCREMENT=9 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Despejando dados para a tabela `friends`
--

INSERT INTO `friends` (`id`, `user_one_id`, `user_two_id`, `status`, `created_at`) VALUES
(5, 3, 1, 'accepted', '2025-10-06 14:43:45'),
(6, 1, 2, 'accepted', '2025-10-06 14:51:12'),
(7, 2, 3, 'accepted', '2025-10-06 17:00:18'),
(8, 16, 3, 'accepted', '2025-10-06 17:04:08');

-- --------------------------------------------------------

--
-- Estrutura para tabela `users`
--

DROP TABLE IF EXISTS `users`;
CREATE TABLE IF NOT EXISTS `users` (
  `id` int NOT NULL AUTO_INCREMENT,
  `nickname` varchar(50) NOT NULL,
  `fullName` varchar(100) DEFAULT NULL,
  `email` varchar(100) NOT NULL,
  `age` int DEFAULT NULL,
  `user_goal` varchar(50) DEFAULT NULL,
  `password_hash` varchar(255) NOT NULL,
  `dob` varchar(20) DEFAULT NULL,
  `photo_path` varchar(255) DEFAULT NULL,
  `plano_assinatura` varchar(50) DEFAULT 'Move Start+',
  `google_fit_connected` tinyint(1) NOT NULL DEFAULT '0',
  `apple_health_connected` tinyint(1) NOT NULL DEFAULT '0',
  `push_notifications_enabled` tinyint(1) NOT NULL DEFAULT '1',
  `email_promotions_enabled` tinyint(1) NOT NULL DEFAULT '0',
  `xp` int NOT NULL DEFAULT '0',
  `level` int NOT NULL DEFAULT '1',
  `streak` int NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`),
  UNIQUE KEY `email_UNIQUE` (`email`),
  UNIQUE KEY `nickname_UNIQUE` (`nickname`)
) ENGINE=InnoDB AUTO_INCREMENT=17 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Despejando dados para a tabela `users`
--

INSERT INTO `users` (`id`, `nickname`, `fullName`, `email`, `age`, `user_goal`, `password_hash`, `dob`, `photo_path`, `plano_assinatura`, `google_fit_connected`, `apple_health_connected`, `push_notifications_enabled`, `email_promotions_enabled`, `xp`, `level`, `streak`) VALUES
(1, 'paulinfps', 'Paulo Daniel', 'paulodaniel0922@gmail.com', 10, NULL, '$2y$10$JGPq3M2tLr.P/0IxoGr51O6GtN1vXZx2Ai0ql9Wv9dCcWh/Aad8rC', '21/08/2007', 'uploads/1_vito.png', 'Move Start+', 0, 0, 1, 1, 1200, 2, 0),
(2, 'Andreza Quintas', 'Andreza', 'andrezaquintasfic@gmail.com', 34, NULL, '$2y$10$CDKsZDa/1ieJ8yJIqbL9Ten3KvTwNI4nltSf.YOrIfM88I548muTm', NULL, NULL, 'Move Start+', 0, 0, 1, 0, 500, 1, 0),
(3, 'Gnzin', 'Gustavo Daniel', 'dinizgustavo38@gmail.com', 34, NULL, '$2y$10$yAazE9OY8VN93XYqOr.7h.RtonnZ28ohoFy88aTskZOrhYDSBMO9W', '01/09/2007', 'uploads/3_imagem_2025-06-08_194422610.png', 'Move Start+', 0, 0, 1, 0, 250, 1, 0),
(16, 'vitin', 'vitin', 'vitin@gmail.com', 17, 'Performance', '$2y$10$/vtuxZhhToL2xn1Up0x6Gemarzlq.cZUPOKSwu3zp9e.FTbkfXd5.', NULL, NULL, 'Move Start+', 0, 0, 1, 0, 0, 1, 0);

-- --------------------------------------------------------

--
-- Estrutura para tabela `user_activity`
--

DROP TABLE IF EXISTS `user_activity`;
CREATE TABLE IF NOT EXISTS `user_activity` (
  `id` int NOT NULL AUTO_INCREMENT,
  `user_id` int NOT NULL,
  `activity_date` date NOT NULL,
  `minutes_exercised` int NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`),
  UNIQUE KEY `user_activity_date` (`user_id`,`activity_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Estrutura para tabela `xp_log`
--

DROP TABLE IF EXISTS `xp_log`;
CREATE TABLE IF NOT EXISTS `xp_log` (
  `id` int NOT NULL AUTO_INCREMENT,
  `user_id` int NOT NULL,
  `xp_amount` int NOT NULL,
  `log_date` date NOT NULL,
  PRIMARY KEY (`id`),
  KEY `user_id_log_date` (`user_id`,`log_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Restrições para tabelas despejadas
--

--
-- Restrições para tabelas `friends`
--
ALTER TABLE `friends`
  ADD CONSTRAINT `friends_ibfk_1` FOREIGN KEY (`user_one_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `friends_ibfk_2` FOREIGN KEY (`user_two_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
