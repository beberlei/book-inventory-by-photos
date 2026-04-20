# Book Inventory 

A quick way to create an inventory of your books or these of your institution.

This project was built for KIDS e.V. (https://kids-bonn.de) to inventory all the
children's books that we have.

## Requirements

* PHP 8.4, Composer (`composer install`)
* OpenAI Key, put into `.env`
* Google Auth Client Id/Secret (put into `.env`)

## Usage

* Run `php bin/inventory`
* You are asked to grant access to your Google Account Photos: Click link and follow
* Then you see a link to pick the photos you want to analyze for the book inventory.
* Then the script starts anlyzing the photos and storing the metadata in a SQLite database on disk.
* If the script interrupts at this point, there is a --resume={id} flag in the output that allows continuing to process the selected photos.
* When the inventory script is completed, run `php bin/export` - it creates a `books.csv` output file.
