# Quick Commands for Pterodactyl

[![Release](https://img.shields.io/github/v/release/CCBlueX/Pterodactyl-Extension-Quick-Commands?style=flat-square)](https://github.com/CCBlueX/Pterodactyl-Extension-Quick-Commands/releases/latest)
[![Downloads](https://img.shields.io/github/downloads/CCBlueX/Pterodactyl-Extension-Quick-Commands/total?style=flat-square)](https://github.com/CCBlueX/Pterodactyl-Extension-Quick-Commands/releases)
[![Pterodactyl](https://img.shields.io/badge/Pterodactyl-2.0-0e4688?style=flat-square)](https://pterodactyl.io)
[![License](https://img.shields.io/github/license/CCBlueX/Pterodactyl-Extension-Quick-Commands?style=flat-square)](LICENSE)

One-click buttons right below the console input for the commands you send every day. Works with every game.

![Console buttons](docs/screenshots/console.png)

## Install

1. Download `quick-commands-<version>.pteroext` from the [latest release](https://github.com/CCBlueX/Pterodactyl-Extension-Quick-Commands/releases/latest).
2. Install and enable it under **Admin → Extensions**.
3. Add buttons under **Admin → Quick Commands**, or with **Edit** below a server's console input.

## Features

- **Buttons for everyone**: admin buttons show on every server or only on the eggs you pick.
- **Buttons per server**: owners and subusers with the **Quick Commands** permission add their own.
- **Several commands with waits**: up to 20 steps per button, sent in order; add `wait 30s` between commands to pause.
- **Ask first**: `{player}` or any `{name}` asks for a value before sending, with an optional confirmation.
- **Colours and icons**: 8 theme colours and any Lucide icon per button.
- **Your order**: drag buttons, or press Alt+Up/Down, to reorder them.
- **Search**: from 9 buttons a search box appears; Enter runs the first match.
- **Safe**: needs the console permission to use, and values cannot add commands of their own.

![Placeholder prompt](docs/screenshots/prompt.png)
