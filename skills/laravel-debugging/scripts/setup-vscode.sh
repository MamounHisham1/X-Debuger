#!/bin/bash

# VS Code Launch Configuration Setup Script for Laravel

set -e

echo "================================"
echo "VS Code Setup for Laravel Debugging"
echo "================================"
echo ""

# Detect if we're in a Laravel project
if [ ! -f "artisan" ]; then
    echo "⚠ Warning: artisan file not found."
    echo "Please run this script from your Laravel project root."
    echo ""
    read -p "Continue anyway? (y/N): " -n 1 -r
    echo ""
    if [[ ! $REPLY =~ ^[Yy]$ ]]; then
        exit 1
    fi
fi

# Create .vscode directory if it doesn't exist
VSCODE_DIR=".vscode"
if [ ! -d "${VSCODE_DIR}" ]; then
    echo "Creating ${VSCODE_DIR} directory..."
    mkdir -p "${VSCODE_DIR}"
fi

# Backup existing launch.json if it exists
LAUNCH_JSON="${VSCODE_DIR}/launch.json"
if [ -f "${LAUNCH_JSON}" ]; then
    BACKUP_FILE="${LAUNCH_JSON}.backup.$(date +%Y%m%d_%H%M%S)"
    echo "Backing up existing ${LAUNCH_JSON} to ${BACKUP_FILE}"
    cp "${LAUNCH_JSON}" "${BACKUP_FILE}"
fi

# Create launch.json
echo "Creating ${LAUNCH_JSON}..."
cat > "${LAUNCH_JSON}" <<'EOF'
{
    "version": "0.2.0",
    "configurations": [
        {
            "name": "Laravel HTTP Request",
            "type": "php",
            "request": "launch",
            "port": 9003,
            "pathMappings": {
                "${workspaceFolder}": "${workspaceFolder}"
            },
            "xdebugSettings": {
                "max_children": 256,
                "max_data": 1024,
                "max_depth": 5
            }
        },
        {
            "name": "Laravel Artisan Command",
            "type": "php",
            "request": "launch",
            "port": 9003,
            "pathMappings": {
                "${workspaceFolder}": "${workspaceFolder}"
            },
            "runtimeArgs": [
                "${workspaceFolder}/artisan",
                "${command:Args}"
            ]
        },
        {
            "name": "Laravel Queue Worker",
            "type": "php",
            "request": "launch",
            "port": 9003,
            "pathMappings": {
                "${workspaceFolder}": "${workspaceFolder}"
            },
            "runtimeArgs": [
                "artisan",
                "queue:work",
                "--once",
                "--tries=1",
                "--timeout=300"
            ]
        },
        {
            "name": "Laravel Tests (Pest)",
            "type": "php",
            "request": "launch",
            "port": 9003,
            "pathMappings": {
                "${workspaceFolder}": "${workspaceFolder}"
            },
            "runtimeArgs": [
                "${workspaceFolder}/vendor/bin/pest",
                "--filter",
                "${selectedText}"
            ]
        },
        {
            "name": "Laravel Run Current Test",
            "type": "php",
            "request": "launch",
            "port": 9003,
            "pathMappings": {
                "${workspaceFolder}": "${workspaceFolder}"
            },
            "runtimeArgs": [
                "vendor/bin/pest",
                "${relativeFile}"
            ]
        },
        {
            "name": "Listen for Xdebug",
            "type": "php",
            "request": "launch",
            "port": 9003,
            "pathMappings": {
                "${workspaceFolder}": "${workspaceFolder}"
            }
        }
    ]
}
EOF

echo "✓ Created ${LAUNCH_JSON}"

# Create .vscode/settings.json if it doesn't exist
SETTINGS_JSON="${VSCODE_DIR}/settings.json"
if [ ! -f "${SETTINGS_JSON}" ]; then
    echo "Creating ${SETTINGS_JSON}..."
    cat > "${SETTINGS_JSON}" <<'EOF'
{
    "php.debug.executablePath": "/usr/bin/php",
    "files.associations": {
        "*.blade.php": "blade"
    },
    "emmet.includeLanguages": {
        "blade": "html"
    },
    "[blade]": {
        "editor.autoClosingBrackets": "always"
    }
}
EOF
    echo "✓ Created ${SETTINGS_JSON}"
else
    echo "ℹ ${SETTINGS_JSON} already exists, skipping"
fi

# Create .vscode/tasks.json for common tasks
TASKS_JSON="${VSCODE_DIR}/tasks.json"
if [ ! -f "${TASKS_JSON}" ]; then
    echo "Creating ${TASKS_JSON}..."
    cat > "${TASKS_JSON}" <<'EOF'
{
    "version": "2.0.0",
    "tasks": [
        {
            "label": "Start Laravel Server",
            "type": "shell",
            "command": "php artisan serve",
            "group": "build",
            "isBackground": true,
            "problemMatcher": []
        },
        {
            "label": "Run Tests",
            "type": "shell",
            "command": "vendor/bin/pest",
            "group": "test",
            "problemMatcher": []
        },
        {
            "label": "Clear Cache",
            "type": "shell",
            "command": "php artisan optimize:clear",
            "problemMatcher": []
        },
        {
            "label": "Migrate Fresh",
            "type": "shell",
            "command": "php artisan migrate:fresh --seed",
            "problemMatcher": []
        }
    ]
}
EOF
    echo "✓ Created ${TASKS_JSON}"
else
    echo "ℹ ${TASKS_JSON} already exists, skipping"
fi

# Create .vscode/extensions.json for recommended extensions
EXTENSIONS_JSON="${VSCODE_DIR}/extensions.json"
if [ ! -f "${EXTENSIONS_JSON}" ]; then
    echo "Creating ${EXTENSIONS_JSON}..."
    cat > "${EXTENSIONS_JSON}" <<'EOF'
{
    "recommendations": [
        "xdebug.php-debug",
        "felixfbecker.php-intellisense",
        "amirmansouri.advanced-php-intellisense",
        "mikestead.dotenv",
        "onecentlin.laravel5-snippets",
        "amirh.phpstorm",
        "felixfbecker.php-pack",
        "tabulous.vscode-dbl-click-to-open"
    ]
}
EOF
    echo "✓ Created ${EXTENSIONS_JSON}"
else
    echo "ℹ ${EXTENSIONS_JSON} already exists, skipping"
fi

echo ""
echo "================================"
echo "VS Code setup complete!"
echo "================================"
echo ""
echo "Created files:"
echo "  ✓ ${VSCODE_DIR}/launch.json"
echo "  ✓ ${VSCODE_DIR}/settings.json"
echo "  ✓ ${VSCODE_DIR}/tasks.json"
echo "  ✓ ${VSCODE_DIR}/extensions.json"
echo ""
echo "Next steps:"
echo "1. Install recommended extensions in VS Code"
echo "2. Reload VS Code window (Ctrl+Shift+P > Reload Window)"
echo "3. Press F5 or click 'Run and Debug' to start debugging"
echo "4. Select 'Laravel HTTP Request' configuration"
echo ""
echo "Available debug configurations:"
echo "  • Laravel HTTP Request"
echo "  • Laravel Artisan Command"
echo "  • Laravel Queue Worker"
echo "  • Laravel Tests (Pest)"
echo "  • Laravel Run Current Test"
echo "  • Listen for Xdebug"
echo ""

# Ask if user wants to open VS Code now
if command -v code &> /dev/null; then
    read -p "Open this project in VS Code now? (y/N): " -n 1 -r
    echo ""
    if [[ $REPLY =~ ^[Yy]$ ]]; then
        code .
        echo "Opening VS Code..."
    fi
fi
