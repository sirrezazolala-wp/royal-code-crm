<?php

declare(strict_types=1);

namespace RoyalCrm\Controllers;

use RoyalCrm\Repositories\UserRepository;
use RoyalCrm\Services\UserService;
use RoyalCrm\Support\ValidationException;

final class UserController extends Controller
{
    public function index(): void
    {
        $this->view('users/index', ['users' => UserRepository::all(), 'form' => [], 'errors' => []]);
    }

    public function store(): void
    {
        try {
            UserService::create($_POST);
        } catch (ValidationException $e) {
            $this->view('users/index', ['users' => UserRepository::all(), 'form' => $_POST, 'errors' => $e->errors]);
            return;
        }
        $this->success('کاربر ساخته شد.');
        redirect('/users');
    }

    public function toggle(int $id): void
    {
        try {
            UserService::toggle($id, $this->userId());
        } catch (ValidationException $e) {
            $this->failBack($e, '/users');
        }
        $this->success('وضعیت کاربر تغییر کرد.');
        redirect('/users');
    }

    public function passwordForm(): void
    {
        $this->view('account/password', ['errors' => []]);
    }

    public function changePassword(): void
    {
        try {
            UserService::changePassword($this->userId(), post('current_password'), post('new_password'), post('confirm_password'));
        } catch (ValidationException $e) {
            $this->view('account/password', ['errors' => $e->errors]);
            return;
        }
        $this->success('رمز عبور تغییر کرد.');
        redirect('/');
    }
}
