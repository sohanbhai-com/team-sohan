RENDER DEPLOYMENT
=================

This project is PHP. Deploy it to Render as a Docker Web Service.

1. Extract this ZIP. All PHP files and Dockerfile are in the project root.
2. Upload the extracted project to a GitHub repository.
3. In Render, choose New -> Blueprint and connect that repository.
   Render will read render.yaml and create the web service and a 1 GB
   persistent disk. The disk requires a paid Render plan.
4. Wait for deployment, then open:
      https://YOUR-SERVICE.onrender.com/install.php
5. Complete the installer. Use that Render URL as the site/system URL.
6. After installation, remove or disable install.php for security.

IMPORTANT
---------
- The persistent disk stores data/, uploads/, and install.lock across deploys.
- Do not remove the persistent disk after installation or your bot data may be lost.
- Keep a backup of the data stored on the disk.
- Render free web services do not provide persistent disks; this configuration
  uses the Starter plan so JSON data and uploaded files survive restarts/deploys.
- If the app needs a custom domain, configure it in Render and update the
  website URL/webhook settings in the app.
