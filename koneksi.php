<?php
$pdo = new PDO(
    'mysql:host=localhost;dbname=reservin;charset=utf8mb4',
    'root',   // user bawaan Laragon
    '',       // password kosong di Laragon
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
     PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
);