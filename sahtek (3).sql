-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Hôte : 127.0.0.1:3307
-- Généré le : ven. 22 mai 2026 à 13:58
-- Version du serveur : 10.4.32-MariaDB
-- Version de PHP : 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Base de données : `sahtek`
--

-- --------------------------------------------------------

--
-- Structure de la table `alertes`
--

CREATE TABLE `alertes` (
  `id` int(11) NOT NULL,
  `titre` varchar(160) NOT NULL,
  `message` text NOT NULL,
  `niveau` enum('INFO','AVERTISSEMENT','CRITIQUE') NOT NULL DEFAULT 'INFO',
  `audience` enum('TOUS','PATIENT','MEDECIN','SECRETAIRE','ADMIN') NOT NULL DEFAULT 'TOUS',
  `cree_par` int(11) DEFAULT NULL,
  `date_creation` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT NULL,
  `updated_by` int(11) DEFAULT NULL,
  `active` tinyint(1) NOT NULL DEFAULT 1,
  `hopital_id` int(11) DEFAULT NULL,
  `secteur_id` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Déchargement des données de la table `alertes`
--

INSERT INTO `alertes` (`id`, `titre`, `message`, `niveau`, `audience`, `cree_par`, `date_creation`, `updated_at`, `updated_by`, `active`, `hopital_id`, `secteur_id`) VALUES
(1, 'Priorité aux urgences cardiologiques', 'Les patients avec douleur thoracique doivent contacter le secrétariat avant de se déplacer.', 'AVERTISSEMENT', 'PATIENT', 2, '2026-05-22 09:05:51', NULL, NULL, 1, 1, 1),
(2, 'Réunion équipe cardiologie', 'Brief quotidien du service cardiologie à 08:30.', 'INFO', 'MEDECIN', 2, '2026-05-22 09:05:51', NULL, NULL, 1, 1, 1),
(6001, 'Urgences saturees', 'Orientation prioritaire vers triage medical avant inscription.', 'CRITIQUE', 'TOUS', 1104, '2026-05-22 09:17:25', NULL, NULL, 1, 104, 1032),
(6002, 'Maintenance imagerie', 'IRM indisponible entre 13h et 15h.', 'AVERTISSEMENT', 'MEDECIN', 1102, '2026-05-22 09:17:25', NULL, NULL, 1, 102, 1013),
(6003, 'Pneumologie', 'Port du masque recommande pour patients fragiles.', 'INFO', 'PATIENT', 1103, '2026-05-22 09:17:25', NULL, NULL, 1, 103, 1021),
(6004, 'Stock medicaments', 'Verifier stock insuline avant consultations endocrinologie.', 'AVERTISSEMENT', 'MEDECIN', 1108, '2026-05-22 09:17:25', NULL, NULL, 1, 108, 1072),
(6005, 'Cardiologie', 'Les cas douleur thoracique passent en priorite.', 'CRITIQUE', 'SECRETAIRE', 1101, '2026-05-22 09:17:25', NULL, NULL, 1, 101, 1001);

-- --------------------------------------------------------

--
-- Structure de la table `annonces`
--

CREATE TABLE `annonces` (
  `id` int(11) NOT NULL,
  `titre` varchar(160) NOT NULL,
  `message` text NOT NULL,
  `type` varchar(40) NOT NULL DEFAULT 'ANNONCE',
  `audience` enum('TOUS','PATIENT','MEDECIN','SECRETAIRE','ADMIN') NOT NULL DEFAULT 'TOUS',
  `cree_par` int(11) DEFAULT NULL,
  `date_creation` timestamp NOT NULL DEFAULT current_timestamp(),
  `hopital_id` int(11) DEFAULT NULL,
  `secteur_id` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `active` tinyint(1) NOT NULL DEFAULT 1,
  `updated_at` datetime DEFAULT NULL,
  `updated_by` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Déchargement des données de la table `annonces`
--

INSERT INTO `annonces` (`id`, `titre`, `message`, `type`, `audience`, `cree_par`, `date_creation`, `hopital_id`, `secteur_id`, `created_at`, `active`, `updated_at`, `updated_by`) VALUES
(1, 'Campagne tension artérielle', 'Une campagne de contrôle gratuit de la tension est organisée cette semaine au service de cardiologie.', 'CAMPAGNE', 'TOUS', 2, '2026-05-22 09:05:50', 1, 1, '2026-05-22 10:05:50', 1, NULL, NULL),
(2, 'Nouveaux horaires de consultation', 'Les consultations du matin commencent à 09:00 pour le service cardiologie.', 'ANNONCE', 'PATIENT', 2, '2026-05-22 09:05:50', 1, 1, '2026-05-22 10:05:50', 1, NULL, NULL),
(5001, 'Campagne don du sang', 'Collecte de sang ouverte au personnel et aux citoyens ce samedi matin.', 'CAMPAGNE', 'TOUS', 1101, '2026-05-22 09:17:25', 101, 1003, '2026-05-22 10:17:25', 1, NULL, NULL),
(5002, 'Consultations oncologie', 'Des consultations supplementaires sont ouvertes cette semaine en oncologie.', 'ANNONCE', 'PATIENT', 1102, '2026-05-22 09:17:25', 102, 1011, '2026-05-22 10:17:25', 1, NULL, NULL),
(5003, 'Vaccination grippe', 'Rappel vaccination grippe pour patients a risque.', 'CAMPAGNE', 'PATIENT', 1103, '2026-05-22 09:17:25', 103, 1021, '2026-05-22 10:17:25', 1, NULL, NULL),
(5004, 'Renforcement urgences', 'Equipe de garde renforcee pour le week-end.', 'URGENT', 'TOUS', 1104, '2026-05-22 09:17:25', 104, 1032, '2026-05-22 10:17:25', 1, NULL, NULL),
(5005, 'Atelier diabete', 'Session education therapeutique diabete jeudi a 10h.', 'ANNONCE', 'PATIENT', 1108, '2026-05-22 09:17:25', 108, 1072, '2026-05-22 10:17:25', 1, NULL, NULL);

-- --------------------------------------------------------

--
-- Structure de la table `disponibilites`
--

CREATE TABLE `disponibilites` (
  `id` int(11) NOT NULL,
  `medecin_id` int(11) NOT NULL,
  `date` date NOT NULL,
  `heure_debut` time NOT NULL,
  `heure_fin` time NOT NULL,
  `max_rendez_vous` int(11) NOT NULL DEFAULT 1,
  `hopital_id` int(11) DEFAULT NULL,
  `secteur_id` int(11) DEFAULT NULL,
  `statut` enum('DISPONIBLE','RESERVE','INDISPONIBLE') NOT NULL DEFAULT 'DISPONIBLE'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Déchargement des données de la table `disponibilites`
--

INSERT INTO `disponibilites` (`id`, `medecin_id`, `date`, `heure_debut`, `heure_fin`, `max_rendez_vous`, `hopital_id`, `secteur_id`, `statut`) VALUES
(1, 4, '2026-05-23', '09:00:00', '09:30:00', 1, 1, 1, 'DISPONIBLE'),
(2, 4, '2026-05-23', '09:30:00', '10:00:00', 1, 1, 1, 'DISPONIBLE'),
(3, 4, '2026-05-24', '11:00:00', '11:30:00', 1, 1, 1, 'DISPONIBLE'),
(4, 6, '2026-05-24', '10:00:00', '10:30:00', 1, 1, 17, 'DISPONIBLE'),
(2001, 1301, '2026-05-22', '08:30:00', '09:00:00', 1, 101, 1001, 'RESERVE'),
(2002, 1301, '2026-05-23', '09:00:00', '09:30:00', 1, 101, 1001, 'DISPONIBLE'),
(2003, 1301, '2026-05-23', '09:30:00', '10:00:00', 1, 101, 1001, 'DISPONIBLE'),
(2004, 1302, '2026-05-23', '10:00:00', '10:30:00', 1, 101, 1002, 'DISPONIBLE'),
(2005, 1303, '2026-05-24', '11:00:00', '11:30:00', 1, 102, 1011, 'DISPONIBLE'),
(2006, 1305, '2026-05-24', '08:30:00', '09:00:00', 1, 103, 1021, 'DISPONIBLE'),
(2007, 1306, '2026-05-25', '13:00:00', '13:30:00', 1, 103, 1022, 'DISPONIBLE'),
(2008, 1307, '2026-05-23', '14:00:00', '14:30:00', 1, 104, 1032, 'DISPONIBLE'),
(2009, 1308, '2026-05-26', '09:00:00', '09:30:00', 1, 104, 1033, 'DISPONIBLE'),
(2010, 1309, '2026-05-23', '08:00:00', '08:30:00', 1, 105, 1041, 'DISPONIBLE'),
(2011, 1310, '2026-05-24', '10:30:00', '11:00:00', 1, 105, 1042, 'DISPONIBLE'),
(2012, 1311, '2026-05-24', '15:00:00', '15:30:00', 1, 106, 1052, 'DISPONIBLE'),
(2013, 1312, '2026-05-25', '09:30:00', '10:00:00', 1, 107, 1062, 'DISPONIBLE'),
(2014, 1313, '2026-05-27', '12:00:00', '12:30:00', 1, 108, 1072, 'DISPONIBLE'),
(2015, 1314, '2026-05-23', '16:00:00', '16:30:00', 1, 109, 1082, 'DISPONIBLE'),
(2016, 4, '2026-05-25', '14:00:00', '14:30:00', 1, 1, 1, 'DISPONIBLE'),
(2017, 4, '2026-05-22', '15:00:00', '15:30:00', 1, 1, 1, 'DISPONIBLE');

-- --------------------------------------------------------

--
-- Structure de la table `hopital`
--

CREATE TABLE `hopital` (
  `id` int(11) NOT NULL,
  `nom` varchar(255) NOT NULL,
  `adresse` varchar(255) NOT NULL,
  `region` varchar(100) NOT NULL,
  `gouvernorat` varchar(120) DEFAULT NULL,
  `telephone` varchar(50) DEFAULT NULL,
  `email` varchar(255) DEFAULT NULL,
  `statut` enum('actif','inactif') NOT NULL DEFAULT 'actif',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Déchargement des données de la table `hopital`
--

INSERT INTO `hopital` (`id`, `nom`, `adresse`, `region`, `gouvernorat`, `telephone`, `email`, `statut`, `created_at`) VALUES
(1, 'Hôpital Charles Nicolle de Tunis', 'Boulevard du 9 Avril 1938, Tunis', 'Grand Tunis', 'Tunis', '+216 71 578 000', 'contact.charlesnicolle@sahtek.tn', 'actif', '2026-05-22 09:05:47'),
(2, 'Hôpital La Rabta de Tunis', 'La Rabta, Tunis', 'Grand Tunis', 'Tunis', '+216 71 262 083', 'contact.rabta@sahtek.tn', 'actif', '2026-05-22 09:05:47'),
(3, 'Hôpital Habib Thameur de Tunis', 'Montfleury, Tunis', 'Grand Tunis', 'Tunis', '+216 71 492 773', 'contact.habibthameur@sahtek.tn', 'actif', '2026-05-22 09:05:47'),
(4, 'CHU Sahloul de Sousse', 'Route Ceinture Sahloul, Sousse', 'Sahel', 'Sousse', '+216 73 369 000', 'contact.sahloul@sahtek.tn', 'actif', '2026-05-22 09:05:47'),
(5, 'CHU Farhat Hached de Sousse', 'Avenue Ibn El Jazzar, Sousse', 'Sahel', 'Sousse', '+216 73 221 411', 'contact.farhathached@sahtek.tn', 'actif', '2026-05-22 09:05:47'),
(6, 'CHU Fattouma Bourguiba de Monastir', 'Avenue du 1er Juin, Monastir', 'Sahel', 'Monastir', '+216 73 460 411', 'contact.fattoumabourguiba@sahtek.tn', 'actif', '2026-05-22 09:05:47'),
(7, 'Hôpital Hédi Chaker de Sfax', 'Route El Ain Km 0,5, Sfax', 'Sud-Est', 'Sfax', '+216 74 242 181', 'contact.hedichaker@sahtek.tn', 'actif', '2026-05-22 09:05:47'),
(8, 'Hôpital Taher Maamouri de Nabeul', 'Mrezga, Nabeul', 'Cap Bon', 'Nabeul', '+216 72 285 000', 'contact.tahermaamouri@sahtek.tn', 'actif', '2026-05-22 09:05:47'),
(101, 'Hopital Militaire Principal de Tunis', 'Rue du Colonel Mohamed Bejaoui, Tunis', 'Grand Tunis', 'Tunis', '+216 71 560 000', 'contact.militaire@sahtek.tn', 'actif', '2026-05-22 09:17:25'),
(102, 'Institut Salah Azaiez', 'Boulevard du 9 Avril 1938, Tunis', 'Grand Tunis', 'Tunis', '+216 71 577 000', 'contact.salahazaiez@sahtek.tn', 'actif', '2026-05-22 09:17:25'),
(103, 'Hopital Mongi Slim La Marsa', 'La Marsa, Tunis', 'Grand Tunis', 'Tunis', '+216 71 749 000', 'contact.mongislim@sahtek.tn', 'actif', '2026-05-22 09:17:25'),
(104, 'CHU Habib Bourguiba de Sfax', 'Route El Ain, Sfax', 'Sud-Est', 'Sfax', '+216 74 242 411', 'contact.habibbourguiba.sfax@sahtek.tn', 'actif', '2026-05-22 09:17:25'),
(105, 'Hopital Ibn El Jazzar de Kairouan', 'Avenue Ibn El Jazzar, Kairouan', 'Centre', 'Kairouan', '+216 77 226 000', 'contact.ibneljazzar@sahtek.tn', 'actif', '2026-05-22 09:17:25'),
(106, 'Hopital Mohamed Ben Sassi de Gabes', 'Avenue Habib Bourguiba, Gabes', 'Sud-Est', 'Gabes', '+216 75 270 000', 'contact.gabes@sahtek.tn', 'actif', '2026-05-22 09:17:25'),
(107, 'Hopital Regional de Bizerte', 'Avenue Hassen Nouri, Bizerte', 'Nord', 'Bizerte', '+216 72 431 000', 'contact.bizerte@sahtek.tn', 'actif', '2026-05-22 09:17:25'),
(108, 'Hopital Regional de Gafsa', 'Cite Ennour, Gafsa', 'Sud-Ouest', 'Gafsa', '+216 76 220 000', 'contact.gafsa@sahtek.tn', 'actif', '2026-05-22 09:17:25'),
(109, 'Hopital Regional de Jendouba', 'Route de Tabarka, Jendouba', 'Nord-Ouest', 'Jendouba', '+216 78 600 000', 'contact.jendouba@sahtek.tn', 'actif', '2026-05-22 09:17:25'),
(110, 'Hopital Regional de Tozeur', 'Avenue Farhat Hached, Tozeur', 'Sud-Ouest', 'Tozeur', '+216 76 452 000', 'contact.tozeur@sahtek.tn', 'actif', '2026-05-22 09:17:25'),
(111, 'Hopital Regional de Kasserine', 'Avenue de l Environnement, Kasserine', 'Centre-Ouest', 'Kasserine', '+216 77 473 000', 'contact.kasserine@sahtek.tn', 'actif', '2026-05-22 09:17:25'),
(112, 'Hopital Mahmoud El Matri Ariana', 'Ariana Ville, Ariana', 'Grand Tunis', 'Ariana', '+216 71 707 000', 'contact.ariana@sahtek.tn', 'actif', '2026-05-22 09:17:25');

-- --------------------------------------------------------

--
-- Structure de la table `notifications`
--

CREATE TABLE `notifications` (
  `id` int(11) NOT NULL,
  `utilisateur_id` int(11) NOT NULL,
  `message` text NOT NULL,
  `date` datetime NOT NULL DEFAULT current_timestamp(),
  `lu` tinyint(1) DEFAULT 0,
  `type` enum('DEMANDE_RENDEZ_VOUS','RENDEZ_VOUS_ACCEPTE','RENDEZ_VOUS_REFUSE') NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Déchargement des données de la table `notifications`
--

INSERT INTO `notifications` (`id`, `utilisateur_id`, `message`, `date`, `lu`, `type`) VALUES
(1, 5, 'Votre rendez-vous cardiologique de démonstration est confirmé.', '2026-05-22 10:05:50', 0, 'RENDEZ_VOUS_ACCEPTE'),
(2, 5, 'Votre demande urgente est en attente de validation par le secrétariat.', '2026-05-22 10:05:50', 0, 'DEMANDE_RENDEZ_VOUS'),
(3, 7, 'Votre demande de rendez-vous pédiatrie est en attente.', '2026-05-22 10:05:50', 0, 'DEMANDE_RENDEZ_VOUS'),
(4001, 1401, 'Votre rendez-vous a ete confirme par le secretariat.', '2026-05-22 10:17:25', 0, 'RENDEZ_VOUS_ACCEPTE'),
(4002, 1402, 'Votre demande de rendez-vous est en attente de validation.', '2026-05-22 10:17:25', 0, 'DEMANDE_RENDEZ_VOUS'),
(4003, 1403, 'Votre demande urgente est en attente de traitement.', '2026-05-22 10:17:25', 0, 'DEMANDE_RENDEZ_VOUS'),
(4004, 1404, 'Votre rendez-vous oncologie est confirme.', '2026-05-22 10:17:25', 1, 'RENDEZ_VOUS_ACCEPTE'),
(4005, 1409, 'Votre rendez-vous a ete refuse. Merci de choisir un autre creneau.', '2026-05-22 10:17:25', 0, 'RENDEZ_VOUS_REFUSE'),
(4006, 1410, 'Votre demande pediatrie est en attente de validation.', '2026-05-22 10:17:25', 0, 'DEMANDE_RENDEZ_VOUS'),
(4007, 1411, 'Votre rendez-vous a ete annule par le secretariat.', '2026-05-22 10:17:25', 0, 'RENDEZ_VOUS_REFUSE'),
(4008, 1412, 'Votre consultation ophtalmologie est confirmee.', '2026-05-22 10:17:25', 0, 'RENDEZ_VOUS_ACCEPTE'),
(4009, 1417, 'Votre demande de rendez-vous a été envoyée au secrétariat.', '2026-05-22 11:34:34', 0, ''),
(4010, 1417, 'Votre rendez-vous a été accepté par le secrétariat.', '2026-05-22 11:34:43', 0, 'RENDEZ_VOUS_ACCEPTE'),
(4011, 5, 'Votre demande de rendez-vous a été envoyée au secrétariat.', '2026-05-22 11:44:13', 0, ''),
(4012, 5, 'Votre rendez-vous a été refusé par le secrétariat.', '2026-05-22 11:46:28', 0, 'RENDEZ_VOUS_REFUSE');

-- --------------------------------------------------------

--
-- Structure de la table `rendez_vous`
--

CREATE TABLE `rendez_vous` (
  `id` int(11) NOT NULL,
  `patient_id` int(11) NOT NULL,
  `medecin_id` int(11) NOT NULL,
  `date` date NOT NULL,
  `heure_debut` time NOT NULL,
  `heure_fin` time NOT NULL,
  `statut` enum('EN_ATTENTE','VALIDE','CONFIRME','ANNULE','REFUSE','TERMINE') NOT NULL DEFAULT 'EN_ATTENTE',
  `emergency_case` tinyint(1) NOT NULL DEFAULT 0,
  `emergency_proof` varchar(255) DEFAULT NULL,
  `validated_by` int(11) DEFAULT NULL,
  `hopital_id` int(11) DEFAULT NULL,
  `secteur_id` int(11) DEFAULT NULL,
  `completed_at` datetime DEFAULT NULL,
  `completed_by` int(11) DEFAULT NULL,
  `hidden_for_doctor` tinyint(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Déchargement des données de la table `rendez_vous`
--

INSERT INTO `rendez_vous` (`id`, `patient_id`, `medecin_id`, `date`, `heure_debut`, `heure_fin`, `statut`, `emergency_case`, `emergency_proof`, `validated_by`, `hopital_id`, `secteur_id`, `completed_at`, `completed_by`, `hidden_for_doctor`) VALUES
(1, 5, 4, '2026-05-22', '09:00:00', '09:30:00', 'VALIDE', 0, NULL, 3, 1, 1, NULL, NULL, 0),
(2, 5, 4, '2026-05-23', '10:00:00', '10:30:00', 'ANNULE', 1, NULL, 3, 1, 1, NULL, NULL, 0),
(3, 7, 6, '2026-05-24', '10:00:00', '10:30:00', 'EN_ATTENTE', 0, NULL, NULL, 1, 17, NULL, NULL, 0),
(3001, 1401, 1301, '2026-05-22', '08:30:00', '09:00:00', 'VALIDE', 0, NULL, 1201, 101, 1001, NULL, NULL, 0),
(3002, 1402, 1301, '2026-05-23', '09:00:00', '09:30:00', 'EN_ATTENTE', 0, NULL, NULL, 101, 1001, NULL, NULL, 0),
(3003, 1403, 1302, '2026-05-23', '10:00:00', '10:30:00', 'EN_ATTENTE', 1, NULL, NULL, 101, 1002, NULL, NULL, 0),
(3004, 1404, 1303, '2026-05-24', '11:00:00', '11:30:00', 'CONFIRME', 0, NULL, 1202, 102, 1011, NULL, NULL, 0),
(3005, 1405, 1305, '2026-05-24', '08:30:00', '09:00:00', 'VALIDE', 0, NULL, 1203, 103, 1021, NULL, NULL, 0),
(3006, 1406, 1306, '2026-05-25', '13:00:00', '13:30:00', 'EN_ATTENTE', 0, NULL, NULL, 103, 1022, NULL, NULL, 0),
(3007, 1407, 1307, '2026-05-23', '14:00:00', '14:30:00', 'EN_ATTENTE', 1, NULL, NULL, 104, 1032, NULL, NULL, 0),
(3008, 1408, 1308, '2026-05-26', '09:00:00', '09:30:00', 'VALIDE', 0, NULL, 1204, 104, 1033, NULL, NULL, 0),
(3009, 1409, 1309, '2026-05-23', '08:00:00', '08:30:00', 'REFUSE', 0, NULL, 1205, 105, 1041, NULL, NULL, 0),
(3010, 1410, 1310, '2026-05-24', '10:30:00', '11:00:00', 'EN_ATTENTE', 0, NULL, NULL, 105, 1042, NULL, NULL, 0),
(3011, 1411, 1311, '2026-05-24', '15:00:00', '15:30:00', 'ANNULE', 0, NULL, 1206, 106, 1052, NULL, NULL, 0),
(3012, 1412, 1312, '2026-05-25', '09:30:00', '10:00:00', 'VALIDE', 0, NULL, 1207, 107, 1062, NULL, NULL, 0),
(3013, 1413, 1313, '2026-05-21', '12:00:00', '12:30:00', 'TERMINE', 0, NULL, 1208, 108, 1072, '2026-05-22 10:17:25', 1313, 1),
(3014, 1414, 1314, '2026-05-23', '16:00:00', '16:30:00', 'EN_ATTENTE', 0, NULL, NULL, 109, 1082, NULL, NULL, 0),
(3015, 1417, 4, '2026-05-22', '15:00:00', '15:30:00', 'VALIDE', 0, NULL, 3, 1, 1, NULL, NULL, 0),
(3016, 5, 1309, '2026-05-23', '08:00:00', '08:30:00', 'EN_ATTENTE', 0, NULL, NULL, 105, 1041, NULL, NULL, 0);

-- --------------------------------------------------------

--
-- Structure de la table `secteurs`
--

CREATE TABLE `secteurs` (
  `id` int(11) NOT NULL,
  `hopital_id` int(11) NOT NULL,
  `nom` varchar(100) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Déchargement des données de la table `secteurs`
--

INSERT INTO `secteurs` (`id`, `hopital_id`, `nom`, `created_at`) VALUES
(1, 1, 'Cardiologie', '2026-05-22 10:05:48'),
(2, 2, 'Cardiologie', '2026-05-22 10:05:48'),
(3, 3, 'Cardiologie', '2026-05-22 10:05:48'),
(4, 4, 'Cardiologie', '2026-05-22 10:05:48'),
(5, 5, 'Cardiologie', '2026-05-22 10:05:48'),
(6, 6, 'Cardiologie', '2026-05-22 10:05:48'),
(7, 7, 'Cardiologie', '2026-05-22 10:05:48'),
(8, 8, 'Cardiologie', '2026-05-22 10:05:48'),
(9, 1, 'Neurologie', '2026-05-22 10:05:48'),
(10, 2, 'Neurologie', '2026-05-22 10:05:48'),
(11, 3, 'Neurologie', '2026-05-22 10:05:48'),
(12, 4, 'Neurologie', '2026-05-22 10:05:48'),
(13, 5, 'Neurologie', '2026-05-22 10:05:48'),
(14, 6, 'Neurologie', '2026-05-22 10:05:48'),
(15, 7, 'Neurologie', '2026-05-22 10:05:48'),
(16, 8, 'Neurologie', '2026-05-22 10:05:48'),
(17, 1, 'Pédiatrie', '2026-05-22 10:05:48'),
(18, 2, 'Pédiatrie', '2026-05-22 10:05:48'),
(19, 3, 'Pédiatrie', '2026-05-22 10:05:48'),
(20, 4, 'Pédiatrie', '2026-05-22 10:05:48'),
(21, 5, 'Pédiatrie', '2026-05-22 10:05:48'),
(22, 6, 'Pédiatrie', '2026-05-22 10:05:48'),
(23, 7, 'Pédiatrie', '2026-05-22 10:05:48'),
(24, 8, 'Pédiatrie', '2026-05-22 10:05:48'),
(25, 1, 'Dermatologie', '2026-05-22 10:05:48'),
(26, 2, 'Dermatologie', '2026-05-22 10:05:48'),
(27, 3, 'Dermatologie', '2026-05-22 10:05:48'),
(28, 4, 'Dermatologie', '2026-05-22 10:05:48'),
(29, 5, 'Dermatologie', '2026-05-22 10:05:48'),
(30, 6, 'Dermatologie', '2026-05-22 10:05:48'),
(31, 7, 'Dermatologie', '2026-05-22 10:05:48'),
(32, 8, 'Dermatologie', '2026-05-22 10:05:48'),
(33, 1, 'Gynécologie', '2026-05-22 10:05:48'),
(34, 2, 'Gynécologie', '2026-05-22 10:05:48'),
(35, 3, 'Gynécologie', '2026-05-22 10:05:48'),
(36, 4, 'Gynécologie', '2026-05-22 10:05:48'),
(37, 5, 'Gynécologie', '2026-05-22 10:05:48'),
(38, 6, 'Gynécologie', '2026-05-22 10:05:48'),
(39, 7, 'Gynécologie', '2026-05-22 10:05:48'),
(40, 8, 'Gynécologie', '2026-05-22 10:05:48'),
(41, 1, 'Orthopédie', '2026-05-22 10:05:48'),
(42, 2, 'Orthopédie', '2026-05-22 10:05:48'),
(43, 3, 'Orthopédie', '2026-05-22 10:05:48'),
(44, 4, 'Orthopédie', '2026-05-22 10:05:48'),
(45, 5, 'Orthopédie', '2026-05-22 10:05:48'),
(46, 6, 'Orthopédie', '2026-05-22 10:05:48'),
(47, 7, 'Orthopédie', '2026-05-22 10:05:48'),
(48, 8, 'Orthopédie', '2026-05-22 10:05:48'),
(49, 1, 'Ophtalmologie', '2026-05-22 10:05:48'),
(50, 2, 'Ophtalmologie', '2026-05-22 10:05:48'),
(51, 3, 'Ophtalmologie', '2026-05-22 10:05:48'),
(52, 4, 'Ophtalmologie', '2026-05-22 10:05:48'),
(53, 5, 'Ophtalmologie', '2026-05-22 10:05:48'),
(54, 6, 'Ophtalmologie', '2026-05-22 10:05:48'),
(55, 7, 'Ophtalmologie', '2026-05-22 10:05:48'),
(56, 8, 'Ophtalmologie', '2026-05-22 10:05:48'),
(57, 1, 'Médecine Générale', '2026-05-22 10:05:48'),
(58, 2, 'Médecine Générale', '2026-05-22 10:05:48'),
(59, 3, 'Médecine Générale', '2026-05-22 10:05:48'),
(60, 4, 'Médecine Générale', '2026-05-22 10:05:48'),
(61, 5, 'Médecine Générale', '2026-05-22 10:05:48'),
(62, 6, 'Médecine Générale', '2026-05-22 10:05:48'),
(63, 7, 'Médecine Générale', '2026-05-22 10:05:48'),
(64, 8, 'Médecine Générale', '2026-05-22 10:05:48'),
(1001, 101, 'Cardiologie', '2026-05-22 10:17:25'),
(1002, 101, 'Neurologie', '2026-05-22 10:17:25'),
(1003, 101, 'Urgences', '2026-05-22 10:17:25'),
(1004, 101, 'Orthopedie', '2026-05-22 10:17:25'),
(1011, 102, 'Oncologie', '2026-05-22 10:17:25'),
(1012, 102, 'Hematologie', '2026-05-22 10:17:25'),
(1013, 102, 'Imagerie', '2026-05-22 10:17:25'),
(1014, 102, 'Chirurgie', '2026-05-22 10:17:25'),
(1021, 103, 'Pneumologie', '2026-05-22 10:17:25'),
(1022, 103, 'Dermatologie', '2026-05-22 10:17:25'),
(1023, 103, 'Medecine Generale', '2026-05-22 10:17:25'),
(1024, 103, 'Pediatrie', '2026-05-22 10:17:25'),
(1031, 104, 'Cardiologie', '2026-05-22 10:17:25'),
(1032, 104, 'Urgences', '2026-05-22 10:17:25'),
(1033, 104, 'Gynecologie', '2026-05-22 10:17:25'),
(1034, 104, 'Neurologie', '2026-05-22 10:17:25'),
(1041, 105, 'Medecine Generale', '2026-05-22 10:17:25'),
(1042, 105, 'Pediatrie', '2026-05-22 10:17:25'),
(1043, 105, 'Orthopedie', '2026-05-22 10:17:25'),
(1044, 105, 'Dermatologie', '2026-05-22 10:17:25'),
(1051, 106, 'Urgences', '2026-05-22 10:17:25'),
(1052, 106, 'Cardiologie', '2026-05-22 10:17:25'),
(1053, 106, 'Gynecologie', '2026-05-22 10:17:25'),
(1054, 106, 'Medecine Generale', '2026-05-22 10:17:25'),
(1061, 107, 'Medecine Generale', '2026-05-22 10:17:25'),
(1062, 107, 'Ophtalmologie', '2026-05-22 10:17:25'),
(1063, 107, 'Pediatrie', '2026-05-22 10:17:25'),
(1064, 107, 'Cardiologie', '2026-05-22 10:17:25'),
(1071, 108, 'Urgences', '2026-05-22 10:17:25'),
(1072, 108, 'Endocrinologie', '2026-05-22 10:17:25'),
(1073, 108, 'Pediatrie', '2026-05-22 10:17:25'),
(1074, 108, 'Dermatologie', '2026-05-22 10:17:25'),
(1081, 109, 'Medecine Generale', '2026-05-22 10:17:25'),
(1082, 109, 'Cardiologie', '2026-05-22 10:17:25'),
(1083, 109, 'Neurologie', '2026-05-22 10:17:25'),
(1084, 109, 'Pediatrie', '2026-05-22 10:17:25'),
(1091, 110, 'Urgences', '2026-05-22 10:17:25'),
(1092, 110, 'Medecine Generale', '2026-05-22 10:17:25'),
(1093, 110, 'Ophtalmologie', '2026-05-22 10:17:25'),
(1094, 110, 'Gynecologie', '2026-05-22 10:17:25'),
(1101, 111, 'Medecine Generale', '2026-05-22 10:17:25'),
(1102, 111, 'Urgences', '2026-05-22 10:17:25'),
(1103, 111, 'Orthopedie', '2026-05-22 10:17:25'),
(1104, 111, 'Pediatrie', '2026-05-22 10:17:25'),
(1111, 112, 'Pneumologie', '2026-05-22 10:17:25'),
(1112, 112, 'Cardiologie', '2026-05-22 10:17:25'),
(1113, 112, 'Dermatologie', '2026-05-22 10:17:25'),
(1114, 112, 'Pediatrie', '2026-05-22 10:17:25');

-- --------------------------------------------------------

--
-- Structure de la table `utilisateurs`
--

CREATE TABLE `utilisateurs` (
  `id` int(11) NOT NULL,
  `nom` varchar(255) NOT NULL,
  `email` varchar(255) NOT NULL,
  `mot_de_passe` varchar(255) NOT NULL,
  `role` enum('PATIENT','MEDECIN','SECRETAIRE','ADMIN','SUPER_ADMIN') NOT NULL,
  `telephone` varchar(20) DEFAULT NULL,
  `specialite` varchar(150) DEFAULT NULL,
  `poste` varchar(150) DEFAULT NULL,
  `hopital_id` int(11) DEFAULT NULL,
  `secteur_id` int(11) DEFAULT NULL,
  `statut_dispo` enum('DISPONIBLE','INDISPONIBLE','URGENCE') NOT NULL DEFAULT 'DISPONIBLE',
  `medical_file` varchar(255) DEFAULT NULL,
  `medical_note` text DEFAULT NULL,
  `actif` tinyint(1) NOT NULL DEFAULT 1,
  `verification_status` enum('PENDING','APPROVED','REJECTED') DEFAULT NULL,
  `doctor_document_path` varchar(255) DEFAULT NULL,
  `verified_by` int(11) DEFAULT NULL,
  `verified_at` datetime DEFAULT NULL,
  `rejection_reason` text DEFAULT NULL,
  `deleted_at` datetime DEFAULT NULL,
  `deleted_by` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Déchargement des données de la table `utilisateurs`
--

INSERT INTO `utilisateurs` (`id`, `nom`, `email`, `mot_de_passe`, `role`, `telephone`, `specialite`, `poste`, `hopital_id`, `secteur_id`, `statut_dispo`, `medical_file`, `medical_note`, `actif`, `verification_status`, `doctor_document_path`, `verified_by`, `verified_at`, `rejection_reason`, `deleted_at`, `deleted_by`) VALUES
(1, 'Amina Ben Youssef', 'superadmin@sahtek.tn', '$2y$10$0XajTXT7ZmeEU9v/d7lamOwPoFFGUIOxSMYVX69oLE5aj4F/woYJG', 'SUPER_ADMIN', '+216 20 100 001', NULL, 'Administration plateforme Sahtek', NULL, NULL, 'DISPONIBLE', NULL, NULL, 1, NULL, NULL, NULL, NULL, NULL, NULL, NULL),
(2, 'Nader Trabelsi', 'admin.tunis@sahtek.tn', '$2y$10$exiqCfL1pIlrUSF8a83H7Oosch/BBOvK/eirOERhEGhrx/K3kr7IS', 'ADMIN', '+216 21 200 002', NULL, 'Mini Admin - Hôpital Charles Nicolle', 1, NULL, 'DISPONIBLE', NULL, NULL, 1, NULL, NULL, NULL, NULL, NULL, NULL, NULL),
(3, 'Leila Gharbi', 'secretaire.cardio@sahtek.tn', '$2y$10$Ys573TdAWRbzE5A6IQVQAOJ0.cSCj1.j8agJeBexACrUh8UHAklce', 'SECRETAIRE', '+216 22 300 003', NULL, 'Secrétaire médicale - Cardiologie', 1, 1, 'DISPONIBLE', NULL, NULL, 1, NULL, NULL, NULL, NULL, NULL, NULL, NULL),
(4, 'Dr. Youssef Mansouri', 'docteur.mansouri@sahtek.tn', '$2y$10$fR42jFCNEbEvMx7ULNT4DOIpe/G96kZr4Inwuo1QCTmYm/whMjXkW', 'MEDECIN', '+216 23 400 004', 'Cardiologie', 'Cardiologue', 1, 1, 'INDISPONIBLE', '../uploads/doctor_documents/demo_cardiologue.pdf', 'Carte professionnelle vérifiée pour la présentation.', 1, 'APPROVED', '../uploads/doctor_documents/demo_cardiologue.pdf', 2, '2026-05-22 10:05:49', NULL, NULL, NULL),
(5, 'Mariem Kacem', 'patient.mariem@sahtek.tn', '$2y$10$KMB5QCxZ9sydXsvI1leP9.i6o425YcoCi4QFsld4PCi1yt6kvA8wG', 'PATIENT', '+216 55 500 005', NULL, NULL, NULL, NULL, 'DISPONIBLE', NULL, NULL, 1, NULL, NULL, NULL, NULL, NULL, NULL, NULL),
(6, 'Dr. Amel Cherif', 'docteur.cherif@sahtek.tn', '$2y$10$fR42jFCNEbEvMx7ULNT4DOIpe/G96kZr4Inwuo1QCTmYm/whMjXkW', 'MEDECIN', '+216 24 400 006', 'Pédiatrie', 'Pédiatre', 1, 17, 'INDISPONIBLE', '../uploads/doctor_documents/demo_pediatre.pdf', 'Compte médecin de démonstration approuvé.', 1, 'APPROVED', '../uploads/doctor_documents/demo_pediatre.pdf', 2, '2026-05-22 10:05:49', NULL, NULL, NULL),
(7, 'Sami Jaziri', 'patient.sami@sahtek.tn', '$2y$10$KMB5QCxZ9sydXsvI1leP9.i6o425YcoCi4QFsld4PCi1yt6kvA8wG', 'PATIENT', '+216 56 500 007', NULL, NULL, NULL, NULL, 'DISPONIBLE', NULL, NULL, 1, NULL, NULL, NULL, NULL, NULL, NULL, NULL),
(1001, 'Salma Ferchichi', 'superadmin.operations@sahtek.tn', '$2y$10$0XajTXT7ZmeEU9v/d7lamOwPoFFGUIOxSMYVX69oLE5aj4F/woYJG', 'SUPER_ADMIN', '+216 20 900 001', NULL, 'Responsable operations plateforme', NULL, NULL, 'DISPONIBLE', NULL, NULL, 1, NULL, NULL, NULL, NULL, NULL, NULL, NULL),
(1101, 'Karim Mejri', 'admin.militaire@sahtek.tn', '$2y$10$exiqCfL1pIlrUSF8a83H7Oosch/BBOvK/eirOERhEGhrx/K3kr7IS', 'ADMIN', '+216 21 901 001', NULL, 'Admin local', 101, NULL, 'DISPONIBLE', NULL, NULL, 1, NULL, NULL, NULL, NULL, NULL, NULL, NULL),
(1102, 'Hanen Baccouche', 'admin.salahazaiez@sahtek.tn', '$2y$10$exiqCfL1pIlrUSF8a83H7Oosch/BBOvK/eirOERhEGhrx/K3kr7IS', 'ADMIN', '+216 21 901 002', NULL, 'Admin local', 102, NULL, 'DISPONIBLE', NULL, NULL, 1, NULL, NULL, NULL, NULL, NULL, NULL, NULL),
(1103, 'Mohamed Kallel', 'admin.mongislim@sahtek.tn', '$2y$10$exiqCfL1pIlrUSF8a83H7Oosch/BBOvK/eirOERhEGhrx/K3kr7IS', 'ADMIN', '+216 21 901 003', NULL, 'Admin local', 103, NULL, 'DISPONIBLE', NULL, NULL, 1, NULL, NULL, NULL, NULL, NULL, NULL, NULL),
(1104, 'Rym Maalej', 'admin.habibbourguiba.sfax@sahtek.tn', '$2y$10$exiqCfL1pIlrUSF8a83H7Oosch/BBOvK/eirOERhEGhrx/K3kr7IS', 'ADMIN', '+216 21 901 004', NULL, 'Admin local', 104, NULL, 'DISPONIBLE', NULL, NULL, 1, NULL, NULL, NULL, NULL, NULL, NULL, NULL),
(1105, 'Nizar Hmida', 'admin.kairouan@sahtek.tn', '$2y$10$exiqCfL1pIlrUSF8a83H7Oosch/BBOvK/eirOERhEGhrx/K3kr7IS', 'ADMIN', '+216 21 901 005', NULL, 'Admin local', 105, NULL, 'DISPONIBLE', NULL, NULL, 1, NULL, NULL, NULL, NULL, NULL, NULL, NULL),
(1106, 'Sonia Zribi', 'admin.gabes@sahtek.tn', '$2y$10$exiqCfL1pIlrUSF8a83H7Oosch/BBOvK/eirOERhEGhrx/K3kr7IS', 'ADMIN', '+216 21 901 006', NULL, 'Admin local', 106, NULL, 'DISPONIBLE', NULL, NULL, 1, NULL, NULL, NULL, NULL, NULL, NULL, NULL),
(1107, 'Walid Chebbi', 'admin.bizerte@sahtek.tn', '$2y$10$exiqCfL1pIlrUSF8a83H7Oosch/BBOvK/eirOERhEGhrx/K3kr7IS', 'ADMIN', '+216 21 901 007', NULL, 'Admin local', 107, NULL, 'DISPONIBLE', NULL, NULL, 1, NULL, NULL, NULL, NULL, NULL, NULL, NULL),
(1108, 'Mouna Yahyaoui', 'admin.gafsa@sahtek.tn', '$2y$10$exiqCfL1pIlrUSF8a83H7Oosch/BBOvK/eirOERhEGhrx/K3kr7IS', 'ADMIN', '+216 21 901 008', NULL, 'Admin local', 108, NULL, 'DISPONIBLE', NULL, NULL, 1, NULL, NULL, NULL, NULL, NULL, NULL, NULL),
(1201, 'Nour Ben Salem', 'secretariat.militaire.cardio@sahtek.tn', '$2y$10$Ys573TdAWRbzE5A6IQVQAOJ0.cSCj1.j8agJeBexACrUh8UHAklce', 'SECRETAIRE', '+216 22 902 001', NULL, 'Secretaire Cardiologie', 101, 1001, 'DISPONIBLE', NULL, NULL, 1, NULL, NULL, NULL, NULL, NULL, NULL, NULL),
(1202, 'Ines Masmoudi', 'secretariat.salahazaiez.onco@sahtek.tn', '$2y$10$Ys573TdAWRbzE5A6IQVQAOJ0.cSCj1.j8agJeBexACrUh8UHAklce', 'SECRETAIRE', '+216 22 902 002', NULL, 'Secretaire Oncologie', 102, 1011, 'DISPONIBLE', NULL, NULL, 1, NULL, NULL, NULL, NULL, NULL, NULL, NULL),
(1203, 'Emna Gharbi', 'secretariat.mongislim.pneumo@sahtek.tn', '$2y$10$Ys573TdAWRbzE5A6IQVQAOJ0.cSCj1.j8agJeBexACrUh8UHAklce', 'SECRETAIRE', '+216 22 902 003', NULL, 'Secretaire Pneumologie', 103, 1021, 'DISPONIBLE', NULL, NULL, 1, NULL, NULL, NULL, NULL, NULL, NULL, NULL),
(1204, 'Wafa Jaziri', 'secretariat.sfax.urgences@sahtek.tn', '$2y$10$Ys573TdAWRbzE5A6IQVQAOJ0.cSCj1.j8agJeBexACrUh8UHAklce', 'SECRETAIRE', '+216 22 902 004', NULL, 'Secretaire Urgences', 104, 1032, 'DISPONIBLE', NULL, NULL, 1, NULL, NULL, NULL, NULL, NULL, NULL, NULL),
(1205, 'Yosra Nasri', 'secretariat.kairouan.general@sahtek.tn', '$2y$10$Ys573TdAWRbzE5A6IQVQAOJ0.cSCj1.j8agJeBexACrUh8UHAklce', 'SECRETAIRE', '+216 22 902 005', NULL, 'Secretaire Medecine Generale', 105, 1041, 'DISPONIBLE', NULL, NULL, 1, NULL, NULL, NULL, NULL, NULL, NULL, NULL),
(1206, 'Sarra Mhenni', 'secretariat.gabes.gyneco@sahtek.tn', '$2y$10$Ys573TdAWRbzE5A6IQVQAOJ0.cSCj1.j8agJeBexACrUh8UHAklce', 'SECRETAIRE', '+216 22 902 006', NULL, 'Secretaire Gynecologie', 106, 1053, 'DISPONIBLE', NULL, NULL, 1, NULL, NULL, NULL, NULL, NULL, NULL, NULL),
(1207, 'Aymen Bouslama', 'secretariat.bizerte.ophta@sahtek.tn', '$2y$10$Ys573TdAWRbzE5A6IQVQAOJ0.cSCj1.j8agJeBexACrUh8UHAklce', 'SECRETAIRE', '+216 22 902 007', NULL, 'Secretaire Ophtalmologie', 107, 1062, 'DISPONIBLE', NULL, NULL, 1, NULL, NULL, NULL, NULL, NULL, NULL, NULL),
(1208, 'Hela Dridi', 'secretariat.gafsa.endo@sahtek.tn', '$2y$10$Ys573TdAWRbzE5A6IQVQAOJ0.cSCj1.j8agJeBexACrUh8UHAklce', 'SECRETAIRE', '+216 22 902 008', NULL, 'Secretaire Endocrinologie', 108, 1072, 'DISPONIBLE', NULL, NULL, 1, NULL, NULL, NULL, NULL, NULL, NULL, NULL),
(1301, 'Dr. Ines Chaabane', 'dr.ines.chaabane@sahtek.tn', '$2y$10$fR42jFCNEbEvMx7ULNT4DOIpe/G96kZr4Inwuo1QCTmYm/whMjXkW', 'MEDECIN', '+216 23 903 001', 'Cardiologie', 'Cardiologue', 101, 1001, 'DISPONIBLE', '../uploads/doctor_documents/ines_chaabane.pdf', 'Profil valide pour demo.', 1, 'APPROVED', '../uploads/doctor_documents/ines_chaabane.pdf', 1101, '2026-05-22 10:17:25', NULL, NULL, NULL),
(1302, 'Dr. Sami Ayadi', 'dr.sami.ayadi@sahtek.tn', '$2y$10$fR42jFCNEbEvMx7ULNT4DOIpe/G96kZr4Inwuo1QCTmYm/whMjXkW', 'MEDECIN', '+216 23 903 002', 'Neurologie', 'Neurologue', 101, 1002, 'URGENCE', '../uploads/doctor_documents/sami_ayadi.pdf', 'Profil valide pour demo.', 1, 'APPROVED', '../uploads/doctor_documents/sami_ayadi.pdf', 1101, '2026-05-22 10:17:25', NULL, NULL, NULL),
(1303, 'Dr. Wiem Bouaziz', 'dr.wiem.bouaziz@sahtek.tn', '$2y$10$fR42jFCNEbEvMx7ULNT4DOIpe/G96kZr4Inwuo1QCTmYm/whMjXkW', 'MEDECIN', '+216 23 903 003', 'Oncologie', 'Oncologue', 102, 1011, 'DISPONIBLE', '../uploads/doctor_documents/wiem_bouaziz.pdf', 'Profil valide pour demo.', 1, 'APPROVED', '../uploads/doctor_documents/wiem_bouaziz.pdf', 1102, '2026-05-22 10:17:25', NULL, NULL, NULL),
(1304, 'Dr. Houssem Triki', 'dr.houssem.triki@sahtek.tn', '$2y$10$fR42jFCNEbEvMx7ULNT4DOIpe/G96kZr4Inwuo1QCTmYm/whMjXkW', 'MEDECIN', '+216 23 903 004', 'Imagerie', 'Radiologue', 102, 1013, 'INDISPONIBLE', '../uploads/doctor_documents/houssem_triki.pdf', 'Profil valide pour demo.', 1, 'APPROVED', '../uploads/doctor_documents/houssem_triki.pdf', 1102, '2026-05-22 10:17:25', NULL, NULL, NULL),
(1305, 'Dr. Amira Saidi', 'dr.amira.saidi@sahtek.tn', '$2y$10$fR42jFCNEbEvMx7ULNT4DOIpe/G96kZr4Inwuo1QCTmYm/whMjXkW', 'MEDECIN', '+216 23 903 005', 'Pneumologie', 'Pneumologue', 103, 1021, 'DISPONIBLE', '../uploads/doctor_documents/amira_saidi.pdf', 'Profil valide pour demo.', 1, 'APPROVED', '../uploads/doctor_documents/amira_saidi.pdf', 1103, '2026-05-22 10:17:25', NULL, NULL, NULL),
(1306, 'Dr. Nabil Guesmi', 'dr.nabil.guesmi@sahtek.tn', '$2y$10$fR42jFCNEbEvMx7ULNT4DOIpe/G96kZr4Inwuo1QCTmYm/whMjXkW', 'MEDECIN', '+216 23 903 006', 'Dermatologie', 'Dermatologue', 103, 1022, 'DISPONIBLE', '../uploads/doctor_documents/nabil_guesmi.pdf', 'Profil valide pour demo.', 1, 'APPROVED', '../uploads/doctor_documents/nabil_guesmi.pdf', 1103, '2026-05-22 10:17:25', NULL, NULL, NULL),
(1307, 'Dr. Mehdi Frikha', 'dr.mehdi.frikha@sahtek.tn', '$2y$10$fR42jFCNEbEvMx7ULNT4DOIpe/G96kZr4Inwuo1QCTmYm/whMjXkW', 'MEDECIN', '+216 23 903 007', 'Urgences', 'Urgentiste', 104, 1032, 'URGENCE', '../uploads/doctor_documents/mehdi_frikha.pdf', 'Profil valide pour demo.', 1, 'APPROVED', '../uploads/doctor_documents/mehdi_frikha.pdf', 1104, '2026-05-22 10:17:25', NULL, NULL, NULL),
(1308, 'Dr. Lobna Mzoughi', 'dr.lobna.mzoughi@sahtek.tn', '$2y$10$fR42jFCNEbEvMx7ULNT4DOIpe/G96kZr4Inwuo1QCTmYm/whMjXkW', 'MEDECIN', '+216 23 903 008', 'Gynecologie', 'Gynecologue', 104, 1033, 'DISPONIBLE', '../uploads/doctor_documents/lobna_mzoughi.pdf', 'Profil valide pour demo.', 1, 'APPROVED', '../uploads/doctor_documents/lobna_mzoughi.pdf', 1104, '2026-05-22 10:17:25', NULL, NULL, NULL),
(1309, 'Dr. Fares Ben Amor', 'dr.fares.benamor@sahtek.tn', '$2y$10$fR42jFCNEbEvMx7ULNT4DOIpe/G96kZr4Inwuo1QCTmYm/whMjXkW', 'MEDECIN', '+216 23 903 009', 'Medecine Generale', 'Medecin generaliste', 105, 1041, 'DISPONIBLE', '../uploads/doctor_documents/fares_benamor.pdf', 'Profil valide pour demo.', 1, 'APPROVED', '../uploads/doctor_documents/fares_benamor.pdf', 1105, '2026-05-22 10:17:25', NULL, NULL, NULL),
(1310, 'Dr. Aicha Makni', 'dr.aicha.makni@sahtek.tn', '$2y$10$fR42jFCNEbEvMx7ULNT4DOIpe/G96kZr4Inwuo1QCTmYm/whMjXkW', 'MEDECIN', '+216 23 903 010', 'Pediatrie', 'Pediatre', 105, 1042, 'DISPONIBLE', '../uploads/doctor_documents/aicha_makni.pdf', 'Profil valide pour demo.', 1, 'APPROVED', '../uploads/doctor_documents/aicha_makni.pdf', 1105, '2026-05-22 10:17:25', NULL, NULL, NULL),
(1311, 'Dr. Elyes Hammami', 'dr.elyes.hammami@sahtek.tn', '$2y$10$fR42jFCNEbEvMx7ULNT4DOIpe/G96kZr4Inwuo1QCTmYm/whMjXkW', 'MEDECIN', '+216 23 903 011', 'Cardiologie', 'Cardiologue', 106, 1052, 'DISPONIBLE', '../uploads/doctor_documents/elyes_hammami.pdf', 'Profil valide pour demo.', 1, 'APPROVED', '../uploads/doctor_documents/elyes_hammami.pdf', 1106, '2026-05-22 10:17:25', NULL, NULL, NULL),
(1312, 'Dr. Marwa Karray', 'dr.marwa.karray@sahtek.tn', '$2y$10$fR42jFCNEbEvMx7ULNT4DOIpe/G96kZr4Inwuo1QCTmYm/whMjXkW', 'MEDECIN', '+216 23 903 012', 'Ophtalmologie', 'Ophtalmologue', 107, 1062, 'DISPONIBLE', '../uploads/doctor_documents/marwa_karray.pdf', 'Profil valide pour demo.', 1, 'APPROVED', '../uploads/doctor_documents/marwa_karray.pdf', 1107, '2026-05-22 10:17:25', NULL, NULL, NULL),
(1313, 'Dr. Chokri Nafti', 'dr.chokri.nafti@sahtek.tn', '$2y$10$fR42jFCNEbEvMx7ULNT4DOIpe/G96kZr4Inwuo1QCTmYm/whMjXkW', 'MEDECIN', '+216 23 903 013', 'Endocrinologie', 'Endocrinologue', 108, 1072, 'DISPONIBLE', '../uploads/doctor_documents/chokri_nafti.pdf', 'Profil valide pour demo.', 1, 'APPROVED', '../uploads/doctor_documents/chokri_nafti.pdf', 1108, '2026-05-22 10:17:25', NULL, NULL, NULL),
(1314, 'Dr. Rim Oueslati', 'dr.rim.oueslati@sahtek.tn', '$2y$10$fR42jFCNEbEvMx7ULNT4DOIpe/G96kZr4Inwuo1QCTmYm/whMjXkW', 'MEDECIN', '+216 23 903 014', 'Cardiologie', 'Cardiologue', 109, 1082, 'DISPONIBLE', '../uploads/doctor_documents/rim_oueslati.pdf', 'Profil valide pour demo.', 1, 'APPROVED', '../uploads/doctor_documents/rim_oueslati.pdf', 1108, '2026-05-22 10:17:25', NULL, NULL, NULL),
(1401, 'Ahmed Ben Ali', 'patient.ahmed.benali@sahtek.tn', '$2y$10$KMB5QCxZ9sydXsvI1leP9.i6o425YcoCi4QFsld4PCi1yt6kvA8wG', 'PATIENT', '+216 55 904 001', NULL, NULL, NULL, NULL, 'DISPONIBLE', NULL, NULL, 1, NULL, NULL, NULL, NULL, NULL, NULL, NULL),
(1402, 'Nadia Lahmar', 'patient.nadia.lahmar@sahtek.tn', '$2y$10$KMB5QCxZ9sydXsvI1leP9.i6o425YcoCi4QFsld4PCi1yt6kvA8wG', 'PATIENT', '+216 55 904 002', NULL, NULL, NULL, NULL, 'DISPONIBLE', NULL, NULL, 1, NULL, NULL, NULL, NULL, NULL, NULL, NULL),
(1403, 'Sofiene Miled', 'patient.sofiene.miled@sahtek.tn', '$2y$10$KMB5QCxZ9sydXsvI1leP9.i6o425YcoCi4QFsld4PCi1yt6kvA8wG', 'PATIENT', '+216 55 904 003', NULL, NULL, NULL, NULL, 'DISPONIBLE', NULL, NULL, 1, NULL, NULL, NULL, NULL, NULL, NULL, NULL),
(1404, 'Rania Feki', 'patient.rania.feki@sahtek.tn', '$2y$10$KMB5QCxZ9sydXsvI1leP9.i6o425YcoCi4QFsld4PCi1yt6kvA8wG', 'PATIENT', '+216 55 904 004', NULL, NULL, NULL, NULL, 'DISPONIBLE', NULL, NULL, 1, NULL, NULL, NULL, NULL, NULL, NULL, NULL),
(1405, 'Tarek Mansour', 'patient.tarek.mansour@sahtek.tn', '$2y$10$KMB5QCxZ9sydXsvI1leP9.i6o425YcoCi4QFsld4PCi1yt6kvA8wG', 'PATIENT', '+216 55 904 005', NULL, NULL, NULL, NULL, 'DISPONIBLE', NULL, NULL, 1, NULL, NULL, NULL, NULL, NULL, NULL, NULL),
(1406, 'Meriem Abassi', 'patient.meriem.abassi@sahtek.tn', '$2y$10$KMB5QCxZ9sydXsvI1leP9.i6o425YcoCi4QFsld4PCi1yt6kvA8wG', 'PATIENT', '+216 55 904 006', NULL, NULL, NULL, NULL, 'DISPONIBLE', NULL, NULL, 1, NULL, NULL, NULL, NULL, NULL, NULL, NULL),
(1407, 'Oussama Dali', 'patient.oussama.dali@sahtek.tn', '$2y$10$KMB5QCxZ9sydXsvI1leP9.i6o425YcoCi4QFsld4PCi1yt6kvA8wG', 'PATIENT', '+216 55 904 007', NULL, NULL, NULL, NULL, 'DISPONIBLE', NULL, NULL, 1, NULL, NULL, NULL, NULL, NULL, NULL, NULL),
(1408, 'Syrine Jlassi', 'patient.syrine.jlassi@sahtek.tn', '$2y$10$KMB5QCxZ9sydXsvI1leP9.i6o425YcoCi4QFsld4PCi1yt6kvA8wG', 'PATIENT', '+216 55 904 008', NULL, NULL, NULL, NULL, 'DISPONIBLE', NULL, NULL, 1, NULL, NULL, NULL, NULL, NULL, NULL, NULL),
(1409, 'Maher Beldi', 'patient.maher.beldi@sahtek.tn', '$2y$10$KMB5QCxZ9sydXsvI1leP9.i6o425YcoCi4QFsld4PCi1yt6kvA8wG', 'PATIENT', '+216 55 904 009', NULL, NULL, NULL, NULL, 'DISPONIBLE', NULL, NULL, 1, NULL, NULL, NULL, NULL, NULL, NULL, NULL),
(1410, 'Asma Chouchane', 'patient.asma.chouchane@sahtek.tn', '$2y$10$KMB5QCxZ9sydXsvI1leP9.i6o425YcoCi4QFsld4PCi1yt6kvA8wG', 'PATIENT', '+216 55 904 010', NULL, NULL, NULL, NULL, 'DISPONIBLE', NULL, NULL, 1, NULL, NULL, NULL, NULL, NULL, NULL, NULL),
(1411, 'Imen Sassi', 'patient.imen.sassi@sahtek.tn', '$2y$10$KMB5QCxZ9sydXsvI1leP9.i6o425YcoCi4QFsld4PCi1yt6kvA8wG', 'PATIENT', '+216 55 904 011', NULL, NULL, NULL, NULL, 'DISPONIBLE', NULL, NULL, 1, NULL, NULL, NULL, NULL, NULL, NULL, NULL),
(1412, 'Khaled Riahi', 'patient.khaled.riahi@sahtek.tn', '$2y$10$KMB5QCxZ9sydXsvI1leP9.i6o425YcoCi4QFsld4PCi1yt6kvA8wG', 'PATIENT', '+216 55 904 012', NULL, NULL, NULL, NULL, 'DISPONIBLE', NULL, NULL, 1, NULL, NULL, NULL, NULL, NULL, NULL, NULL),
(1413, 'Nesrine Bouzid', 'patient.nesrine.bouzid@sahtek.tn', '$2y$10$KMB5QCxZ9sydXsvI1leP9.i6o425YcoCi4QFsld4PCi1yt6kvA8wG', 'PATIENT', '+216 55 904 013', NULL, NULL, NULL, NULL, 'DISPONIBLE', NULL, NULL, 1, NULL, NULL, NULL, NULL, NULL, NULL, NULL),
(1414, 'Fathi Rezgui', 'patient.fathi.rezgui@sahtek.tn', '$2y$10$KMB5QCxZ9sydXsvI1leP9.i6o425YcoCi4QFsld4PCi1yt6kvA8wG', 'PATIENT', '+216 55 904 014', NULL, NULL, NULL, NULL, 'DISPONIBLE', NULL, NULL, 1, NULL, NULL, NULL, NULL, NULL, NULL, NULL),
(1415, 'Yasmine Arfaoui', 'patient.yasmine.arfaoui@sahtek.tn', '$2y$10$KMB5QCxZ9sydXsvI1leP9.i6o425YcoCi4QFsld4PCi1yt6kvA8wG', 'PATIENT', '+216 55 904 015', NULL, NULL, NULL, NULL, 'DISPONIBLE', NULL, NULL, 1, NULL, NULL, NULL, NULL, NULL, NULL, NULL),
(1416, 'Bilel Kefi', 'patient.bilel.kefi@sahtek.tn', '$2y$10$KMB5QCxZ9sydXsvI1leP9.i6o425YcoCi4QFsld4PCi1yt6kvA8wG', 'PATIENT', '+216 55 904 016', NULL, NULL, NULL, NULL, 'DISPONIBLE', NULL, NULL, 1, NULL, NULL, NULL, NULL, NULL, NULL, NULL),
(1417, 'Mariem Demo PFA 20260522103408', 'patient.demo.20260522103408@sahtek.tn', '$2y$10$VGxQnpnOpPVrYWNsxaUlwujuRao76h2kSTj9.DOOJx3wR.w0qlcx2', 'PATIENT', '22111222', NULL, NULL, NULL, NULL, 'DISPONIBLE', NULL, NULL, 1, NULL, NULL, NULL, NULL, NULL, NULL, NULL);

--
-- Index pour les tables déchargées
--

--
-- Index pour la table `alertes`
--
ALTER TABLE `alertes`
  ADD PRIMARY KEY (`id`),
  ADD KEY `cree_par` (`cree_par`);

--
-- Index pour la table `annonces`
--
ALTER TABLE `annonces`
  ADD PRIMARY KEY (`id`);

--
-- Index pour la table `disponibilites`
--
ALTER TABLE `disponibilites`
  ADD PRIMARY KEY (`id`),
  ADD KEY `medecin_id` (`medecin_id`),
  ADD KEY `hopital_id` (`hopital_id`),
  ADD KEY `secteur_id` (`secteur_id`);

--
-- Index pour la table `hopital`
--
ALTER TABLE `hopital`
  ADD PRIMARY KEY (`id`);

--
-- Index pour la table `notifications`
--
ALTER TABLE `notifications`
  ADD PRIMARY KEY (`id`),
  ADD KEY `utilisateur_id` (`utilisateur_id`);

--
-- Index pour la table `rendez_vous`
--
ALTER TABLE `rendez_vous`
  ADD PRIMARY KEY (`id`),
  ADD KEY `patient_id` (`patient_id`),
  ADD KEY `medecin_id` (`medecin_id`),
  ADD KEY `hopital_id` (`hopital_id`),
  ADD KEY `secteur_id` (`secteur_id`);

--
-- Index pour la table `secteurs`
--
ALTER TABLE `secteurs`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_secteur_hopital_nom` (`hopital_id`,`nom`),
  ADD KEY `idx_secteurs_hopital` (`hopital_id`);

--
-- Index pour la table `utilisateurs`
--
ALTER TABLE `utilisateurs`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `email` (`email`),
  ADD KEY `hopital_id` (`hopital_id`),
  ADD KEY `secteur_id` (`secteur_id`);

--
-- AUTO_INCREMENT pour les tables déchargées
--

--
-- AUTO_INCREMENT pour la table `alertes`
--
ALTER TABLE `alertes`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6006;

--
-- AUTO_INCREMENT pour la table `annonces`
--
ALTER TABLE `annonces`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5006;

--
-- AUTO_INCREMENT pour la table `disponibilites`
--
ALTER TABLE `disponibilites`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2018;

--
-- AUTO_INCREMENT pour la table `hopital`
--
ALTER TABLE `hopital`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=113;

--
-- AUTO_INCREMENT pour la table `notifications`
--
ALTER TABLE `notifications`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4013;

--
-- AUTO_INCREMENT pour la table `rendez_vous`
--
ALTER TABLE `rendez_vous`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3017;

--
-- AUTO_INCREMENT pour la table `secteurs`
--
ALTER TABLE `secteurs`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=1115;

--
-- AUTO_INCREMENT pour la table `utilisateurs`
--
ALTER TABLE `utilisateurs`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=1418;

--
-- Contraintes pour les tables déchargées
--

--
-- Contraintes pour la table `disponibilites`
--
ALTER TABLE `disponibilites`
  ADD CONSTRAINT `disponibilites_ibfk_1` FOREIGN KEY (`medecin_id`) REFERENCES `utilisateurs` (`id`) ON DELETE CASCADE;

--
-- Contraintes pour la table `notifications`
--
ALTER TABLE `notifications`
  ADD CONSTRAINT `notifications_ibfk_1` FOREIGN KEY (`utilisateur_id`) REFERENCES `utilisateurs` (`id`) ON DELETE CASCADE;

--
-- Contraintes pour la table `rendez_vous`
--
ALTER TABLE `rendez_vous`
  ADD CONSTRAINT `rendez_vous_ibfk_1` FOREIGN KEY (`patient_id`) REFERENCES `utilisateurs` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `rendez_vous_ibfk_2` FOREIGN KEY (`medecin_id`) REFERENCES `utilisateurs` (`id`) ON DELETE CASCADE;

--
-- Contraintes pour la table `secteurs`
--
ALTER TABLE `secteurs`
  ADD CONSTRAINT `fk_secteurs_hopital` FOREIGN KEY (`hopital_id`) REFERENCES `hopital` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Contraintes pour la table `utilisateurs`
--
ALTER TABLE `utilisateurs`
  ADD CONSTRAINT `utilisateurs_ibfk_1` FOREIGN KEY (`hopital_id`) REFERENCES `hopital` (`id`) ON DELETE SET NULL;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
