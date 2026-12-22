@echo off
chcp 65001 >nul
setlocal EnableExtensions
title 推送 family-finance 仓库到 GitHub

echo ============================================================
echo    family-finance 仓库推送脚本
echo ============================================================
echo.

echo [步骤 1/6] 检查 Git 环境...
git --version >nul 2>&1
if errorlevel 1 (
    echo [失败] 未检测到 Git。
    echo 请先安装 Git for Windows：https://git-scm.com/download/win
    echo 安装完成后重新双击运行本脚本。
    echo.
    pause
    exit /b 1
)
echo [成功] Git 环境检查通过。
echo.

echo [步骤 2/6] 请输入 bundle 文件和目标目录...
set "SCRIPT_DIR=%~dp0"
set "DEFAULT_BUNDLE=%SCRIPT_DIR%family-finance-repo.bundle"
set "DEFAULT_TARGET=F:\www\family-finance"

set "BUNDLE="
set /p "BUNDLE=请输入 bundle 完整路径 [直接回车使用默认值：%DEFAULT_BUNDLE%]："
if not defined BUNDLE set "BUNDLE=%DEFAULT_BUNDLE%"
set "BUNDLE=%BUNDLE:"=%"
if not defined BUNDLE set "BUNDLE=%DEFAULT_BUNDLE%"
for %%I in ("%BUNDLE%") do set "BUNDLE=%%~fI"

if not exist "%BUNDLE%" (
    echo.
    echo [失败] 找不到 bundle 文件。
    echo 请确认路径正确后重新运行本脚本。
    echo.
    pause
    exit /b 1
)
echo [成功] 已找到 bundle 文件："%BUNDLE%"
echo.

set "TARGET="
set /p "TARGET=请输入目标目录完整路径 [直接回车使用默认值：%DEFAULT_TARGET%]："
if not defined TARGET set "TARGET=%DEFAULT_TARGET%"
set "TARGET=%TARGET:"=%"
if not defined TARGET set "TARGET=%DEFAULT_TARGET%"
for %%I in ("%TARGET%") do set "TARGET=%%~fI"
echo 目标目录："%TARGET%"
echo.

echo [步骤 3/6] 检查目标目录...
if exist "%TARGET%\" goto target_dir_exists
if exist "%TARGET%" goto target_is_file

mkdir "%TARGET%"
if errorlevel 1 (
    echo [失败] 无法创建目标目录。
    echo 请检查路径是否正确以及是否有写入权限。
    echo.
    pause
    exit /b 1
)
echo [成功] 已创建目标目录："%TARGET%"
echo.
goto prepare_clone

:target_is_file
echo [失败] 目标路径已存在且不是文件夹。
echo 请更换目标目录后重试，脚本未修改或覆盖任何文件。
echo.
pause
exit /b 1

:target_dir_exists
if exist "%TARGET%\.git" goto target_is_repo

set "TARGET_NONEMPTY="
for /f "delims=" %%F in ('dir /b /a "%TARGET%" 2^>nul') do if exist "%TARGET%\%%F" set "TARGET_NONEMPTY=1"
if defined TARGET_NONEMPTY goto target_not_empty

echo [成功] 目标目录存在且为空："%TARGET%"
echo.
goto prepare_clone

:target_not_empty
echo [失败] 目标目录已存在且非空，但不是 Git 仓库。
echo 请先清空该目录或更换目标目录后重试。
echo 脚本未修改或覆盖任何文件。
echo.
pause
exit /b 1

:target_is_repo
echo [成功] 目标目录是 Git 仓库："%TARGET%"
echo.

echo [步骤 4/6] 从 bundle 更新本地仓库...
pushd "%TARGET%"
if errorlevel 1 (
    echo [失败] 无法进入目标目录，请检查目录权限。
    echo.
    pause
    exit /b 1
)
git pull "%BUNDLE%" main
if errorlevel 1 (
    echo.
    echo [失败] 从 bundle 拉取 main 分支失败。
    echo 请检查 bundle 文件是否完整，以及本地仓库是否存在冲突或权限问题。
    echo 脚本未执行重置或删除，请手动检查后重试。
    echo.
    pause
    exit /b 1
)
echo [成功] 已从 bundle 更新本地仓库。
echo.
goto setup_origin

:prepare_clone
echo [步骤 4/6] 从 bundle 克隆 main 分支...
git clone --branch main "%BUNDLE%" "%TARGET%"
if errorlevel 1 (
    echo.
    echo [失败] 从 bundle 克隆仓库失败。
    echo 请确认 bundle 文件包含 main 分支且目标目录可写。
    echo.
    pause
    exit /b 1
)
echo [成功] 已从 bundle 克隆仓库。
echo.
pushd "%TARGET%"
if errorlevel 1 (
    echo [失败] 无法进入克隆后的目标目录，请检查目录权限。
    echo.
    pause
    exit /b 1
)
goto setup_origin

:setup_origin
echo [步骤 5/6] 配置远程仓库并检查远程 main 分支...
set "REMOTE_URL=https://github.com/zitengxinmitu/family-finance.git"

git remote get-url origin >nul 2>&1
if errorlevel 1 (
    git remote add origin "%REMOTE_URL%"
    if errorlevel 1 (
        echo [失败] 添加远程仓库 origin 失败。
        echo 请确认当前目录是有效的 Git 仓库。
        echo.
        pause
        exit /b 1
    )
    echo [成功] 已添加远程仓库 origin：%REMOTE_URL%
) else (
    git remote set-url origin "%REMOTE_URL%"
    if errorlevel 1 (
        echo [失败] 更新远程仓库 origin 地址失败。
        echo.
        pause
        exit /b 1
    )
    echo [成功] 已更新远程仓库 origin 地址。
)
echo.

set "REMOTE_HAS_MAIN="
set "REMOTE_HEADS_FILE=%TEMP%\family-finance-remote-heads-%RANDOM%.tmp"
git ls-remote --heads origin main > "%REMOTE_HEADS_FILE%" 2>nul
if errorlevel 1 (
    if exist "%REMOTE_HEADS_FILE%" del /f /q "%REMOTE_HEADS_FILE%" >nul 2>&1
    echo [失败] 无法访问远程仓库 origin。
    echo 请检查网络连接、代理设置以及 GitHub 访问权限。
    echo.
    pause
    exit /b 1
)
for /f "usebackq delims=" %%L in ("%REMOTE_HEADS_FILE%") do set "REMOTE_HAS_MAIN=1"
del /f /q "%REMOTE_HEADS_FILE%" >nul 2>&1

if not defined REMOTE_HAS_MAIN goto remote_no_main

echo [成功] 远程仓库已存在 main 分支。
git fetch origin
if errorlevel 1 (
    echo [失败] 获取远程 main 分支失败。
    echo 请检查网络连接、代理设置以及 GitHub 访问权限。
    echo.
    pause
    exit /b 1
)
echo [成功] 已获取远程 main 分支。

git merge --allow-unrelated-histories --no-edit origin/main
if errorlevel 1 (
    echo [失败] 合并远程 main 分支失败，可能存在冲突。
    echo 脚本不会自动重置或删除文件，请手动解决冲突后重新运行。
    echo.
    pause
    exit /b 1
)
echo [成功] 已合并远程 main 分支。
echo.
goto ensure_main

:remote_no_main
echo [成功] 远程仓库尚无 main 分支，无需合并。
echo.

:ensure_main
echo [步骤 6/6] 确认本地 main 分支并推送到 GitHub...
git branch -M main
if errorlevel 1 (
    echo [失败] 将本地分支重命名为 main 失败。
    echo.
    pause
    exit /b 1
)
echo [成功] 本地分支已确认命名为 main。

git push -u origin main
if errorlevel 1 (
    echo.
    echo [失败] 推送 main 分支到 GitHub 失败。
    echo 请检查 GitHub 登录状态、仓库写入权限以及网络连接。
    echo 可解决问题后重新运行本脚本，脚本不会强制推送。
    echo.
    pause
    exit /b 1
)
echo [成功] 已将 main 分支推送到 GitHub。
echo.
echo ============================================================
echo    全部完成！
echo    远程仓库：%REMOTE_URL%
echo ============================================================
echo.
popd
pause
exit /b 0
