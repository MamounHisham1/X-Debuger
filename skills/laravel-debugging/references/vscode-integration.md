# VS Code Integration for Laravel Debugging

## Extension Installation

Install required VS Code extensions:
1. **PHP Debug** by Felix Becker (xdebug)
2. **PHP Intelephense** (optional, for IntelliSense)
3. **Laravel Extra Intellisense** (optional)

## Launch Configurations

### Basic Laravel HTTP Request

```json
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
}
```

### Artisan Command Debugging

```json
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
}
```

**Usage:**
1. Set breakpoints in command or application code
2. Press F5 or click "Run and Debug"
3. Type command name (e.g., `migrate:fresh --seed`)

### Queue Worker Debugging

```json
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
        "--tries=1",
        "--timeout=300"
    ]
}
```

**Usage:**
1. Set breakpoints in job handlers
2. Start debugging session
3. Dispatch jobs to queue

### Pest/PHPUnit Test Debugging

```json
{
    "name": "Laravel Tests (Pest)",
    "type": "php",
    "request": "launch",
    "port": 9003,
    "pathMappings": {
        "${workspaceFolder}": "${workspaceFolder}"
    },
    "runtimeArgs": [
        "vendor/bin/pest",
        "--filter",
        "${selectedText}"
    ]
}
```

**Usage:**
1. Select test name in code
2. Press F5
3. Only runs selected test

### Specific Test File

```json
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
}
```

### Laravel Dusk (Browser Tests)

```json
{
    "name": "Laravel Dusk",
    "type": "php",
    "request": "launch",
    "port": 9003,
    "pathMappings": {
        "${workspaceFolder}": "${workspaceFolder}"
    },
    "runtimeArgs": [
        "artisan",
        "dusk",
        "${filter}"
    ],
    "env": {
        "APP_URL": "http://localhost:8000"
    }
}
```

## Xdebug Settings

### Variable Limits

```json
"xdebugSettings": {
    "max_children": 256,
    "max_data": 1024,
    "max_depth": 5
}
```

- `max_children` - Maximum number of array/object children to display
- `max_data` - Maximum string length displayed
- `max_depth` - Maximum depth of nested structures

### Path Mappings

**Local development:**
```json
"pathMappings": {
    "${workspaceFolder}": "${workspaceFolder}"
}
```

**Docker/VM:**
```json
"pathMappings": {
    "/var/www/html": "${workspaceFolder}"
}
```

**Homestead:**
```json
"pathMappings": {
    "/home/vagrant/code": "${workspaceFolder}"
}
```

**WSL2:**
```json
"pathMappings": {
    "/mnt/c/projects/myapp": "${workspaceFolder}"
}
```

## Debugging Features

### Breakpoints

**Set breakpoint:** Click in left gutter or press F9

**Conditional breakpoint:**
1. Right-click on breakpoint
2. Select "Edit Breakpoint..."
3. Enter condition: `$user->id === 1`

**Logpoint:** (Non-breaking breakpoint)
1. Right-click in gutter
2. Select "Add Logpoint..."
3. Enter message: `User ID: {$user->id}`

### Variable Inspection

**Hover over variable** - Shows value in tooltip

**Variables panel:**
- LOCALS - Variables in current scope
- GLOBALS - Superglobals
- SUPERGLOBALS - $_GET, $_POST, etc.

**Watch panel:**
Add expressions to watch: `$user->posts->count()`

**Call Stack panel:**
Shows execution stack. Click to navigate frames.

### Debug Console

Execute PHP code in debug console:

```
Auth::check()
$request->all()
DB::getQueryLog()
config('app.env')
```

### Debug Actions

- **Continue** (F5) - Run until next breakpoint
- **Step Over** (F10) - Next line (skip functions)
- **Step Into** (F11) - Enter functions
- **Step Out** (Shift+F11) - Exit current function
- **Restart** (Ctrl+Shift+F5) - Restart debugging
- **Stop** (Shift+F5) - Stop debugging

## Workspace Configuration

### .vscode/settings.json

```json
{
    "php.debug.executablePath": "/usr/bin/php",
    "xdebug.maxChildren": 256,
    "xdebug.maxData": 1024,
    "xdebug.maxDepth": 5,
    "files.associations": {
        "*.php": "php"
    }
}
```

### .vscode/tasks.json

```json
{
    "version": "2.0.0",
    "tasks": [
        {
            "label": "Start Laravel Server",
            "type": "shell",
            "command": "php artisan serve",
            "group": "build",
            "isBackground": true
        },
        {
            "label": "Run Tests",
            "type": "shell",
            "command": "vendor/bin/pest",
            "group": "test"
        }
    ]
}
```

## Multi-Root Workspace

### Structure

```
workspace.code-workspace
├── samsar-api/ (Laravel)
├── samsar-mobile/ (React Native)
└── .vscode/
    └── launch.json
```

### launch.json (workspace level)

```json
{
    "version": "0.2.0",
    "configurations": [
        {
            "name": "Laravel API",
            "type": "php",
            "request": "launch",
            "port": 9003,
            "pathMappings": {
                "${workspaceFolder:samsar-api}": "${workspaceFolder:samsar-api}"
            }
        }
    ]
}
```

## Troubleshooting

### "Cannot connect to debugger"

**Solutions:**
1. Verify Xdebug is listening: `netstat -an | grep 9003`
2. Check port matches php.ini configuration
3. Restart PHP-FPM: `sudo systemctl restart php-fpm`
4. Check firewall settings
5. Verify xdebug.mode includes "debug"

### "Breakpoints not hit"

**Solutions:**
1. Verify pathMappings are correct
2. Check if code is actually being executed
3. Clear opcache: `php artisan opcache:clear`
4. Restart PHP-FPM
5. Check Xdebug log: `/tmp/xdebug.log`

### "Slow debugging"

**Solutions:**
1. Reduce max_children, max_data, max_depth
2. Disable Xdebug for production
3. Use conditional breakpoints
4. Profile with Xdebug to find bottlenecks

### "Path mapping issues"

**Check actual path:**
```php
echo __FILE__;
```

**Use absolute paths in launch.json:**
```json
"pathMappings": {
    "/var/www/html": "/absolute/path/to/project"
}
```

## Keyboard Shortcuts

| Action | Shortcut (Windows/Linux) | Shortcut (macOS) |
|--------|-------------------------|------------------|
| Start Debugging | F5 | F5 |
| Stop Debugging | Shift+F5 | Shift+F5 |
| Restart | Ctrl+Shift+F5 | Cmd+Shift+F5 |
| Step Over | F10 | F10 |
| Step Into | F11 | F11 |
| Step Out | Shift+F11 | Shift+F11 |
| Continue | F5 | F5 |
| Toggle Breakpoint | F9 | F9 |

## Tips & Tricks

1. **Use launch.json variables:**
   - `${workspaceFolder}` - Current workspace
   - `${file}` - Current file
   - `${relativeFile}` - Relative path
   - `${fileBasenameNoExtension}` - Filename without extension

2. **Compound configurations:**
   Run multiple configs together (server + debugger)

3. **Debug auto-start:**
   Set `"launch.autoStart": false` to prevent auto-debug

4. **Xdebug log:**
   Enable detailed logging for troubleshooting

5. **Breakpoint groups:**
   Organize breakpoints by feature/test

## Resources

- VS Code PHP Debug: https://github.com/xdebug/vscode-php-debug
- Xdebug Documentation: https://xdebug.org/docs
- VS Code Debugging: https://code.visualstudio.com/docs/editor/debugging
