from apoio_importar import ligar_bd

def main():
    ligacao = ligar_bd()
    try:
        cursor = ligacao.cursor()
        cursor.execute("SELECT DB_NAME()")
        print("Base de dados:", cursor.fetchone()[0])
    finally:
        ligacao.close()


if __name__ == "__main__":
    main()
